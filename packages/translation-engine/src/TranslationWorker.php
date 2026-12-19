<?php

namespace Itqan\TranslationEngine;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\Models\TranslationRevision;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Models\TranslationSuggestion;
use Throwable;

/**
 * Does one piece of queued translation work (spec 2.7):
 * reuse history, then memory, and only then ask the translator; check the
 * result; publish it if nothing is published yet, otherwise suggest it.
 */
class TranslationWorker
{
    public function __construct(
        private readonly TranslationManager $manager,
        private readonly TranslationMemoryService $memory,
        private readonly TranslationValidator $validator,
        private readonly TranslationGlossary $glossary,
    ) {}

    /** @return string what happened, for logs and tests */
    public function process(int $requestId): string
    {
        $token = $this->claim($requestId);

        if ($token === null) {
            return 'skipped';
        }

        $request = TranslationRequest::query()->with('source')->findOrFail($requestId);

        // One tracking ID for this piece of work, kept across all its tries (API standard item 33).
        if ($request->correlation_id === null) {
            $request->forceFill(['correlation_id' => (string) Str::uuid()])->saveQuietly();
        }
        $source = $request->source;

        if (! $source || ! $source->active) {
            return $this->finish($request, $token, TranslationRequest::CANCELLED, null, null, 'The English field is empty, hidden or deleted.');
        }

        if ($source->source_version !== $request->source_version) {
            return $this->finish($request, $token, TranslationRequest::SUPERSEDED, null, null, 'The English changed again before this ran.');
        }

        $published = Translation::query()->where('source_id', $source->id)->where('locale', $request->locale)->first();

        if (! $request->force && $published && $published->isCurrentFor($source)) {
            return $this->finish($request, $token, TranslationRequest::COMPLETED, 'unchanged', null);
        }

        $memoryKey = $this->memory->key($source, $request->locale);
        $candidate = null;
        $origin = null;
        $usage = null;

        if (! $request->force) {
            [$candidate, $origin] = $this->fromHistory($source, $request->locale);

            // Saved memory that changes a glossary word is not reused; it is translated again.
            if ($candidate === null && ($saved = $this->memory->find($memoryKey))
                && $this->glossary->missing($source->source_text, (string) $saved->value) === []) {
                $this->memory->markUsed($saved);
                [$candidate, $origin] = [$saved->value, 'memory'];
            }
        }

        if ($candidate === null) {
            try {
                [$candidate, $origin, $usage] = $this->generate($request, $source, $memoryKey);
            } catch (TranslationProviderException $e) {
                return $this->fail($request, $token, $e);
            } catch (Throwable $e) {
                Log::warning('Translation request '.$request->id.' failed: '.$e::class);

                return $this->fail($request, $token, new TranslationProviderException('Unexpected error: '.Str::limit($e->getMessage(), 200), category: 'unexpected'));
            }
        }

        return $this->publishOrSuggest($request, $token, $source, $candidate, $origin, $memoryKey, $usage);
    }

    /** Takes the request for this worker. Null when another worker has it, or it is not due. */
    private function claim(int $requestId): ?string
    {
        $token = Str::random(40);
        $now = now();

        $claimed = TranslationRequest::query()
            ->whereKey($requestId)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', TranslationRequest::PENDING)
                    ->where(fn ($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', $now)))
                ->orWhere(fn ($q) => $q->where('status', TranslationRequest::PROCESSING)->where('lease_expires_at', '<', $now)))
            ->update([
                'status' => TranslationRequest::PROCESSING,
                'lease_token' => $token,
                'lease_expires_at' => $now->copy()->addSeconds((int) config('translation.lease_seconds', 120)),
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => $now,
            ]);

        return $claimed === 1 ? $token : null;
    }

    /**
     * An earlier published text for this exact English (e.g. the English was
     * changed and then changed back).
     *
     * @return array{0:?string,1:?string}
     */
    private function fromHistory(TranslationSource $source, string $locale): array
    {
        $revision = TranslationRevision::query()
            ->whereHas('translation', fn ($q) => $q->where('source_id', $source->id)->where('locale', $locale))
            ->where('source_hash', $source->source_hash)
            ->when(config('translation.driver') !== 'fake', fn ($q) => $q->where('origin', '!=', 'fake'))
            ->orderByDesc('revision')
            ->first();

        return $revision ? [$revision->value, 'history'] : [null, null];
    }

    /**
     * Asks the translator, under a lock per memory key so two workers never
     * pay for the same text. No database transaction is open during the call.
     *
     * Cost: other waiting texts in the same language are sent in the same call
     * (a micro-batch, config translation.cost.batch_size), so the instructions
     * and glossary are paid once for all of them. Identical texts in a batch
     * are sent once. A text the checks reject is tried once more on its own
     * before it fails, so one bad answer never fails the whole batch.
     *
     * @return array{0:string,1:string,2:?array}
     */
    private function generate(TranslationRequest $request, TranslationSource $source, string $memoryKey): array
    {
        $lock = Cache::lock('translation-memory:'.$memoryKey, (int) config('translation.lease_seconds', 120));

        if (! $lock->block(15)) {
            throw new TranslationProviderException('Another worker is translating the same text. Will try again.', true, 30, 'busy', deferred: true);
        }

        $companions = [];

        try {
            if (! $request->force && ($saved = $this->memory->find($memoryKey))
                && $this->glossary->missing($source->source_text, (string) $saved->value) === []) {
                $this->memory->markUsed($saved);

                return [$saved->value, 'memory', null];
            }

            $main = ['request' => $request, 'source' => $source, 'key' => $memoryKey, 'token' => null, 'lock' => null];
            $companions = $request->force ? [] : $this->companions($request, $source, $memoryKey);
            $entries = [$main, ...$companions];

            try {
                $results = $this->translateEntries($request, $entries);
            } catch (TranslationProviderException $e) {
                foreach ($companions as $companion) {
                    $this->fail($companion['request'], $companion['token'], $e);
                }

                throw $e;
            }

            // The other texts of the batch are finished here; the main one by process().
            foreach ($companions as $i => $companion) {
                $result = $results[$i + 1];

                if ($result['error'] !== null) {
                    $this->fail($companion['request'], $companion['token'], $result['error']);

                    continue;
                }

                $this->publishOrSuggest($companion['request'], $companion['token'], $companion['source'], $result['value'], $result['origin'], $companion['key'], $result['usage']);
            }

            if ($results[0]['error'] !== null) {
                throw $results[0]['error'];
            }

            return [$results[0]['value'], $results[0]['origin'], $results[0]['usage']];
        } finally {
            $lock->release();

            foreach ($companions as $companion) {
                $companion['lock']?->release();
            }
        }
    }

    /**
     * Claims other waiting work in the same language to send in the same call.
     * Work that needs no translator (unchanged, in history or memory) is
     * finished at once on the way. Each claimed text is locked by memory key.
     *
     * @return list<array{request:TranslationRequest,source:TranslationSource,key:string,token:string,lock:?Lock}>
     */
    private function companions(TranslationRequest $request, TranslationSource $source, string $memoryKey): array
    {
        $size = max(1, (int) config('translation.cost.batch_size', 1));

        if ($size === 1) {
            return [];
        }

        $maxCharacters = max(500, (int) config('translation.cost.batch_characters', 4000));
        $characters = mb_strlen($source->source_text);
        $held = [$memoryKey => true];
        $companions = [];

        $ids = TranslationRequest::query()
            ->where('locale', $request->locale)
            ->where('status', TranslationRequest::PENDING)
            ->where('force', false)
            ->whereKeyNot($request->id)
            ->where(fn ($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now()))
            ->orderBy('id')
            ->limit($size * 3)
            ->pluck('id');

        foreach ($ids as $id) {
            if (count($companions) >= $size - 1) {
                break;
            }

            $token = $this->claim($id);

            if ($token === null) {
                continue;
            }

            $other = TranslationRequest::query()->with('source')->find($id);

            if ($other->correlation_id === null) {
                $other->forceFill(['correlation_id' => (string) Str::uuid()])->saveQuietly();
            }

            $otherSource = $other->source;

            if (! $otherSource || ! $otherSource->active) {
                $this->finish($other, $token, TranslationRequest::CANCELLED, null, null, 'The English field is empty, hidden or deleted.');

                continue;
            }

            if ($otherSource->source_version !== $other->source_version) {
                $this->finish($other, $token, TranslationRequest::SUPERSEDED, null, null, 'The English changed again before this ran.');

                continue;
            }

            $published = Translation::query()->where('source_id', $otherSource->id)->where('locale', $other->locale)->first();

            if ($published && $published->isCurrentFor($otherSource)) {
                $this->finish($other, $token, TranslationRequest::COMPLETED, 'unchanged', null);

                continue;
            }

            $key = $this->memory->key($otherSource, $other->locale);
            [$candidate, $origin] = $this->fromHistory($otherSource, $other->locale);

            if ($candidate === null && ($saved = $this->memory->find($key))
                && $this->glossary->missing($otherSource->source_text, (string) $saved->value) === []) {
                $this->memory->markUsed($saved);
                [$candidate, $origin] = [$saved->value, 'memory'];
            }

            if ($candidate !== null) {
                $this->publishOrSuggest($other, $token, $otherSource, $candidate, $origin, $key, null);

                continue;
            }

            $length = mb_strlen($otherSource->source_text);

            if ($characters + $length > $maxCharacters) {
                $this->release($other, $token);

                continue;
            }

            $lock = null;

            if (! isset($held[$key])) {
                $lock = Cache::lock('translation-memory:'.$key, (int) config('translation.lease_seconds', 120));

                if (! $lock->get()) {
                    // Another worker is translating this text right now.
                    $this->release($other, $token);

                    continue;
                }

                $held[$key] = true;
            }

            $characters += $length;
            $companions[] = ['request' => $other, 'source' => $otherSource, 'key' => $key, 'token' => $token, 'lock' => $lock];
        }

        return $companions;
    }

    /**
     * Sends the texts in one call (identical texts once), checks every answer,
     * tries a rejected text once more on its own, and saves good answers to
     * memory. A failure of the call itself is thrown for all of them.
     *
     * @param  list<array{request:TranslationRequest,source:TranslationSource,key:string}>  $entries
     * @return list<array{value:?string,origin:?string,usage:?array,error:?TranslationProviderException}> in the same order
     */
    private function translateEntries(TranslationRequest $request, array $entries): array
    {
        $locale = $request->locale;
        $items = [];
        $itemOf = [];

        foreach ($entries as $i => $entry) {
            $id = 's'.$entry['source']->id;
            // The same text in two places is sent once and used for both.
            $existing = array_search($entry['key'], array_column($items, 'key'), true);
            $itemOf[$i] = $existing === false ? $id : $items[$existing]['id'];

            if ($existing === false) {
                $items[] = [
                    'id' => $id,
                    'key' => $entry['key'],
                    'text' => $entry['source']->source_text,
                    'context' => $entry['source']->context_key,
                    'format' => $entry['source']->content_format,
                ];
            }
        }

        $result = $this->call($request, $items);
        $origin = $result['provider'] === 'fake' ? 'fake' : 'ai';
        $totalCharacters = max(1, array_sum(array_map(fn (array $item) => mb_strlen($item['text']), $items)));
        $out = [];

        foreach ($entries as $i => $entry) {
            $source = $entry['source'];
            $value = $result['items'][$itemOf[$i]] ?? null;
            $usage = $this->shareOfUsage($result['usage'] ?? null, mb_strlen($source->source_text) / $totalCharacters, count($items));
            $problems = is_string($value) ? $this->problems($source, $value, $locale) : ['The translator did not return the requested item.'];

            // One more try on its own before failing: one bad answer in a batch is often just bad luck.
            if ($problems !== [] && count($items) > 1) {
                try {
                    $solo = $this->call($entry['request'], [[
                        'id' => 's'.$source->id,
                        'key' => $entry['key'],
                        'text' => $source->source_text,
                        'context' => $source->context_key,
                        'format' => $source->content_format,
                    ]]);
                    $value = $solo['items']['s'.$source->id] ?? null;
                    $usage = $solo['usage'] ?? null;
                    $problems = is_string($value) ? $this->problems($source, $value, $locale) : ['The translator did not return the requested item.'];
                } catch (TranslationProviderException $e) {
                    $out[] = ['value' => null, 'origin' => null, 'usage' => null, 'error' => $e];

                    continue;
                }
            }

            if ($problems !== []) {
                $out[] = ['value' => null, 'origin' => null, 'usage' => null, 'error' => new TranslationProviderException('The translation was rejected: '.implode(' ', $problems), category: 'rejected')];

                continue;
            }

            $value = str_replace(["\r\n", "\r"], "\n", trim((string) $value));
            $this->rememberResult($entry['request'], $source, $entry['key'], $value, $result);
            $out[] = ['value' => $value, 'origin' => $origin, 'usage' => $usage, 'error' => null];
        }

        return $out;
    }

    /**
     * One call to the translator, or to the backup when the main one is
     * unavailable (its answers go through exactly the same checks).
     *
     * @param  list<array{id:string,text:string,context:string,format:string}>  $items
     * @return array{items:array<string,string>,usage?:array,provider:string,model?:?string}
     */
    private function call(TranslationRequest $request, array $items): array
    {
        $items = array_map(fn (array $item) => array_diff_key($item, ['key' => true]), $items);
        $context = [
            'glossary' => $this->glossary->termsFor(implode("\n", array_column($items, 'text'))),
            'correlation_id' => $request->correlation_id,
            'reference' => 'translation_request:'.$request->id.' ('.$request->locale.')'.(count($items) > 1 ? ' +'.(count($items) - 1).' batched' : ''),
        ];
        $sourceLocale = Languages::source();

        try {
            $result = $this->manager->provider()->translate($items, $sourceLocale, $request->locale, $context);
        } catch (TranslationProviderException $e) {
            // Main translator unavailable: try the backup, if one is set up.
            $fallback = TranslationManager::shouldUseFallback($e) ? $this->manager->fallbackProvider() : null;

            if ($fallback === null) {
                throw $e;
            }

            Log::warning('[Translation] Main translator unavailable ('.$e->category.'), using the backup "'.$fallback->name().'".', ['request_id' => $request->id]);

            try {
                $result = $fallback->translate($items, $sourceLocale, $request->locale, $context);
            } catch (TranslationProviderException $backup) {
                throw new TranslationProviderException(
                    'Main translator: '.$e->getMessage().' Backup "'.$fallback->name().'": '.$backup->getMessage(),
                    $e->temporary || $backup->temporary,
                    $e->retryAfterSeconds ?? $backup->retryAfterSeconds,
                    $e->category,
                    $e->deferred && $backup->deferred,
                    $e->correlationId,
                );
            }
        }

        if (count($result['items'] ?? []) !== count($items)) {
            throw new TranslationProviderException('The translator did not return the requested items.', category: 'invalid_response');
        }

        return $result;
    }

    /** @return list<string> */
    private function problems(TranslationSource $source, string $value, string $locale): array
    {
        $value = str_replace(["\r\n", "\r"], "\n", trim($value));
        $problems = $this->validator->problems($source->source_text, $value, $source->content_format, $locale);

        foreach ($this->glossary->missing($source->source_text, $value) as $term) {
            $problems[] = 'It must keep the glossary word "'.$term.'" exactly as written.';
        }

        return $problems;
    }

    /** Saves a checked answer to memory, so the same text is never paid for again. */
    private function rememberResult(TranslationRequest $request, TranslationSource $source, string $memoryKey, string $value, array $result): void
    {
        $saved = $this->memory->find($memoryKey);

        if ($saved && $this->glossary->missing($source->source_text, (string) $saved->value) !== []) {
            // The saved entry changed a glossary word: the new, correct one replaces it.
            $saved->forceFill(['value' => $value, 'provider' => $result['provider'], 'model' => $result['model'] ?? null, 'origin' => $result['provider'] === 'fake' ? 'fake' : 'ai'])->save();
        } elseif (! $request->force || ! $saved) {
            // A forced fresh translation never replaces the saved memory entry.
            $this->memory->remember($source, $request->locale, $value, $result['provider'], $result['model'] ?? null, [
                'request_id' => $request->id,
                'source_id' => $source->id,
                'source_version' => $source->source_version,
            ]);
        }
    }

    /** A text's share of a batched call's tokens, by its length, so totals stay right. */
    private function shareOfUsage(?array $usage, float $share, int $batchSize): ?array
    {
        if ($usage === null) {
            return null;
        }

        foreach (['input_tokens', 'cached_input_tokens', 'output_tokens'] as $key) {
            if (isset($usage[$key]) && $batchSize > 1) {
                $usage[$key] = (int) round($usage[$key] * $share);
            }
        }

        return $batchSize > 1 ? $usage + ['batched_with' => $batchSize - 1] : $usage;
    }

    /** Gives back claimed work that is not done now, without counting a try. */
    private function release(TranslationRequest $request, string $token): void
    {
        TranslationRequest::query()->whereKey($request->id)->where('lease_token', $token)->update([
            'status' => TranslationRequest::PENDING,
            'lease_token' => null,
            'lease_expires_at' => null,
            'attempts' => DB::raw('CASE WHEN attempts > 0 THEN attempts - 1 ELSE 0 END'),
            'updated_at' => now(),
        ]);
    }

    private function publishOrSuggest(TranslationRequest $request, string $token, TranslationSource $source, string $value, string $origin, string $memoryKey, ?array $usage): string
    {
        return DB::transaction(function () use ($request, $token, $source, $value, $origin, $memoryKey, $usage): string {
            $source = TranslationSource::query()->lockForUpdate()->findOrFail($source->id);
            $fresh = TranslationRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($fresh->lease_token !== $token || $fresh->status !== TranslationRequest::PROCESSING) {
                return 'lost-lease';
            }

            if ($source->source_version !== $fresh->source_version || ! $source->active) {
                $this->close($fresh, TranslationRequest::SUPERSEDED, null, $origin, $memoryKey, $usage);

                return 'superseded';
            }

            $published = Translation::query()
                ->where('source_id', $source->id)
                ->where('locale', $fresh->locale)
                ->lockForUpdate()
                ->first();

            if (! $published) {
                $translation = Translation::query()->create([
                    'source_id' => $source->id,
                    'locale' => $fresh->locale,
                    'value' => $value,
                    'source_hash' => $source->source_hash,
                    'source_version' => $source->source_version,
                    'source_text' => $source->source_text,
                    'revision' => 1,
                    'origin' => $origin,
                    'published_at' => now(),
                ]);
                TranslationRevision::query()->create([
                    'translation_id' => $translation->id,
                    'revision' => 1,
                    'value' => $value,
                    'source_hash' => $source->source_hash,
                    'source_version' => $source->source_version,
                    'source_text' => $source->source_text,
                    'origin' => $origin,
                ]);
                $this->close($fresh, TranslationRequest::COMPLETED, 'published', $origin, $memoryKey, $usage);

                return 'published';
            }

            if ($published->value === $value) {
                // Same words already live: just note they fit the new English.
                $published->forceFill([
                    'source_hash' => $source->source_hash,
                    'source_version' => $source->source_version,
                    'source_text' => $source->source_text,
                ])->save();
                $this->close($fresh, TranslationRequest::COMPLETED, 'unchanged', $origin, $memoryKey, $usage);

                return 'unchanged';
            }

            if ($origin === 'history') {
                // The English was changed back to wording that already had a live
                // translation in this language: bring that one back, the same way in
                // every language, instead of asking to review it again.
                TranslationSuggestion::query()
                    ->where('source_id', $source->id)
                    ->where('locale', $fresh->locale)
                    ->where('status', TranslationSuggestion::PENDING)
                    ->update(['status' => TranslationSuggestion::SUPERSEDED]);

                $published->revisions()->whereNull('archived_at')->update(['archived_at' => now()]);
                $next = $published->revision + 1;
                $published->forceFill([
                    'value' => $value,
                    'source_hash' => $source->source_hash,
                    'source_version' => $source->source_version,
                    'source_text' => $source->source_text,
                    'revision' => $next,
                    'origin' => 'history',
                    'published_at' => now(),
                ])->save();
                TranslationRevision::query()->create([
                    'translation_id' => $published->id,
                    'revision' => $next,
                    'value' => $value,
                    'source_hash' => $source->source_hash,
                    'source_version' => $source->source_version,
                    'source_text' => $source->source_text,
                    'origin' => 'history',
                ]);
                $this->close($fresh, TranslationRequest::COMPLETED, 'restored', $origin, $memoryKey, $usage);

                return 'restored';
            }

            // Something is live already: never replace it, ask an admin instead.
            TranslationSuggestion::query()
                ->where('source_id', $source->id)
                ->where('locale', $fresh->locale)
                ->where('status', TranslationSuggestion::PENDING)
                ->update(['status' => TranslationSuggestion::SUPERSEDED]);

            TranslationSuggestion::query()->create([
                'source_id' => $source->id,
                'locale' => $fresh->locale,
                'source_hash' => $source->source_hash,
                'source_version' => $source->source_version,
                'source_text' => $source->source_text,
                'base_revision' => $published->revision,
                'value' => $value,
                'origin' => $origin,
                'status' => TranslationSuggestion::PENDING,
                'generation_ref' => $fresh->generation_key,
            ]);
            $this->close($fresh, TranslationRequest::COMPLETED, 'suggested', $origin, $memoryKey, $usage);

            return 'suggested';
        });
    }

    private function close(TranslationRequest $request, string $status, ?string $result, ?string $origin, ?string $memoryKey, ?array $usage): void
    {
        $request->forceFill([
            'status' => $status,
            'result' => $result,
            'result_origin' => $origin,
            'memory_key' => $memoryKey,
            'usage' => $usage,
            'error' => null,
            'error_category' => null,
            'lease_token' => null,
            'lease_expires_at' => null,
            'completed_at' => now(),
        ])->save();
    }

    private function finish(TranslationRequest $request, string $token, string $status, ?string $result, ?string $origin, ?string $note = null): string
    {
        $updated = TranslationRequest::query()
            ->whereKey($request->id)
            ->where('lease_token', $token)
            ->update([
                'status' => $status,
                'result' => $result,
                'result_origin' => $origin,
                'error' => $note,
                'lease_token' => null,
                'lease_expires_at' => null,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);

        return $updated ? ($result ?? $status) : 'lost-lease';
    }

    /**
     * Deferred work (translator switched off, paused, over budget, busy) waits
     * and is tried again later without counting as a try. Anything else has
     * already had its automatic retries inside ApiClient, so it is marked
     * failed: kept for checking, shown on the notice board, and retried by an
     * admin ("Try again") or translation:retry-failed (API standard items 7, 11, 28).
     */
    private function fail(TranslationRequest $request, string $token, TranslationProviderException $e): string
    {
        $update = [
            'error' => Str::limit($e->getMessage(), 1000),
            'error_category' => $e->category ?? ($e->temporary ? 'unexpected' : 'rejected'),
            'lease_token' => null,
            'lease_expires_at' => null,
            'updated_at' => now(),
        ];

        if ($e->deferred) {
            $update += [
                'status' => TranslationRequest::PENDING,
                'next_retry_at' => now()->addSeconds(max(30, $e->retryAfterSeconds ?? 300)),
                'attempts' => DB::raw('CASE WHEN attempts > 0 THEN attempts - 1 ELSE 0 END'),
            ];
        } else {
            $update += ['status' => TranslationRequest::FAILED, 'next_retry_at' => null];
        }

        TranslationRequest::query()->whereKey($request->id)->where('lease_token', $token)->update($update);

        // The scheduled safety net (DispatchPendingTranslations) picks deferred work up again when it is due.
        return $e->deferred ? 'deferred' : 'failed';
    }
}
