<?php

namespace Itqan\TranslationEngine;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Itqan\ApiGateway\ApiCallException;
use Itqan\TranslationEngine\Contracts\TranslationProvider;
use Itqan\TranslationEngine\Jobs\GenerateTranslation;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Models\TranslationSuggestion;
use Itqan\TranslationEngine\Providers\FakeTranslationProvider;
use Itqan\TranslationEngine\Providers\OpenAiTranslationProvider;
use Throwable;

/**
 * Keeps the registered English fields up to date and queues translation
 * work when English really changes (spec 3.2). Never calls the translator.
 */
class TranslationManager
{
    private static ?bool $ready = null;

    public function __construct(private readonly TranslationRegistry $registry) {}

    /** False until the translation tables exist (e.g. during a deploy before migrate). */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::hasTable('translation_sources') && Schema::hasTable('languages');
            } catch (Throwable) {
                return false;
            }
        }

        return self::$ready;
    }

    public static function forgetReady(): void
    {
        self::$ready = null;
    }

    public function enabled(): bool
    {
        return (bool) config('translation.enabled');
    }

    public function provider(): TranslationProvider
    {
        return match (config('translation.driver')) {
            'fake' => app(FakeTranslationProvider::class),
            'openai' => app(OpenAiTranslationProvider::class),
            default => throw new TranslationProviderException(
                'The translator "'.config('translation.driver').'" is not known. Use TRANSLATION_DRIVER=openai or fake.',
                category: 'not_configured',
                deferred: true,
                retryAfterSeconds: 3600,
            ),
        };
    }

    /**
     * The backup translator, or null when none is set up (config/translation.php
     * 'fallback'). Only offered behind the real translator, never the demo one.
     */
    public function fallbackProvider(): ?TranslationProvider
    {
        if (config('translation.driver') !== 'openai' || config('translation.fallback.driver') !== 'openai_compatible') {
            return null;
        }

        foreach (['key', 'url', 'model'] as $setting) {
            if (trim((string) config('translation.fallback.'.$setting)) === '') {
                return null;
            }
        }

        return OpenAiTranslationProvider::fallback();
    }

    /**
     * Whether a failure means the main translator is unavailable (so the backup
     * may be tried), rather than a problem with one text or an admin's choice.
     */
    public static function shouldUseFallback(TranslationProviderException $e): bool
    {
        return in_array($e->category, [
            ApiCallException::NETWORK,
            ApiCallException::TIMEOUT,
            ApiCallException::RATE_LIMITED,
            ApiCallException::SERVER_ERROR,
            ApiCallException::AUTH,
            ApiCallException::PERMISSION,
            ApiCallException::QUOTA,
            ApiCallException::NOT_FOUND,
            ApiCallException::CIRCUIT_OPEN,
            ApiCallException::BUDGET,
            ApiCallException::NOT_CONFIGURED,
            ApiCallException::DEADLINE,
        ], true);
    }

    /** @return Collection<int,Language> languages that get translations made */
    public function targetLanguages(): Collection
    {
        return Language::query()->targets()->where('auto_translate', true)->ordered()->get();
    }

    /**
     * Brings one record's English fields up to date. Unchanged text does
     * nothing; changed text gets a new version and new work for each language.
     */
    public function syncModel(Model $model): void
    {
        $type = $this->registry->typeOf($model);

        if ($type === null || ! self::ready()) {
            return;
        }

        $fields = $this->registry->fieldsFor($model);
        $seen = [];

        foreach ($fields as $field) {
            $this->syncField($field);
            $seen[] = $field->field;
        }

        // Fields no longer registered (config changed) stop being translated; history is kept.
        $gone = TranslationSource::query()
            ->where('source_type', $type)
            ->where('source_key', (string) $model->getKey())
            ->whereNotIn('field', $seen ?: [''])
            ->where('active', true)
            ->get();

        foreach ($gone as $source) {
            $this->deactivate($source);
        }

        // Records whose words change with this one (e.g. the items of a hidden section).
        foreach ($this->registry->dependents($model) as $dependent) {
            $this->syncModel($dependent);
        }
    }

    /**
     * The fixed wording of the page templates (config/ui_text.php): new or
     * changed English is registered (and queued when $queue is true), removed
     * entries stop being translated. Cheap when nothing changed.
     *
     * @return list<TranslationRequest> the work it queued
     */
    public function syncPageText(bool $queue = true): array
    {
        if (! self::ready()) {
            return [];
        }

        $created = [];
        $seen = [];

        foreach ($this->registry->pageTextFields() as $field) {
            array_push($created, ...$this->syncField($field, $queue));
            $seen[] = $field->sourceKey;
        }

        TranslationSource::query()
            ->where('source_type', TranslationRegistry::TYPE_PAGE_TEXT)
            ->whereNotIn('source_key', $seen ?: [''])
            ->where('active', true)
            ->get()
            ->each(fn (TranslationSource $source) => $this->deactivate($source));

        return $created;
    }

    /** A deleted record: its fields stop being translated; history is kept. */
    public function removeModel(Model $model): void
    {
        $type = $this->registry->typeOf($model);

        if ($type === null || ! self::ready()) {
            return;
        }

        TranslationSource::query()
            ->where('source_type', $type)
            ->where('source_key', (string) $model->getKey())
            ->where('active', true)
            ->get()
            ->each(fn (TranslationSource $source) => $this->deactivate($source));
    }

    /**
     * Saves one English field. Returns the work it queued.
     *
     * @return list<TranslationRequest>
     */
    public function syncField(TranslatableField $field, bool $queue = true): array
    {
        $created = DB::transaction(function () use ($field, $queue): array {
            $hash = TranslationMemoryService::sourceHash($field->text);

            $source = TranslationSource::query()
                ->where('source_type', $field->sourceType)
                ->where('source_key', $field->sourceKey)
                ->where('field', $field->field)
                ->lockForUpdate()
                ->first();

            if (! $source) {
                $source = TranslationSource::query()->create([
                    'source_type' => $field->sourceType,
                    'source_key' => $field->sourceKey,
                    'field' => $field->field,
                    'source_text' => $field->text,
                    'source_hash' => $hash,
                    'source_version' => 1,
                    'context_key' => $field->contextKey,
                    'content_format' => $field->format,
                    'active' => $field->active,
                    'group_key' => $field->groupKey,
                    'label' => $field->label,
                ]);
            } else {
                $changed = $source->source_hash !== $hash
                    || $source->context_key !== $field->contextKey
                    || $source->content_format !== $field->format;

                $source->fill([
                    'active' => $field->active,
                    'group_key' => $field->groupKey,
                    'label' => $field->label,
                ]);

                if ($changed) {
                    $source->fill([
                        'source_text' => $field->text,
                        'source_hash' => $hash,
                        'source_version' => $source->source_version + 1,
                        'context_key' => $field->contextKey,
                        'content_format' => $field->format,
                    ]);
                    $this->supersedeOpenWork($source);
                }

                if ($source->isDirty()) {
                    $source->save();
                }

                if ($changed && $source->active) {
                    app(TranslationChangeLog::class)->add($source->id);
                }

                if (! $source->active) {
                    $this->supersedeOpenWork($source);
                }
            }

            return $queue && $source->active && $this->enabled() ? $this->queueMissing($source, null, false, $this->debounceUntil()) : [];
        });

        $this->dispatch($created);

        return $created;
    }

    /**
     * Creates work for every language that has no translation for the
     * current English and no work for it yet. Already-done work is never repeated.
     *
     * @param  list<string>|null  $locales
     * @return list<TranslationRequest>
     */
    public function queueMissing(TranslationSource $source, ?array $locales = null, bool $dryRun = false, ?\DateTimeInterface $dueAt = null): array
    {
        $created = [];

        foreach ($this->targetLanguages() as $language) {
            if ($locales !== null && ! in_array($language->code, $locales, true)) {
                continue;
            }

            if ($this->needsWork($source, $language->code)) {
                if ($dryRun) {
                    $created[] = new TranslationRequest(['source_id' => $source->id, 'locale' => $language->code, 'source_version' => $source->source_version]);

                    continue;
                }

                $created[] = TranslationRequest::query()->create([
                    'generation_key' => $source->id.':'.$source->source_version.':'.$language->code.':1',
                    'source_id' => $source->id,
                    'locale' => $language->code,
                    'source_version' => $source->source_version,
                    'status' => TranslationRequest::PENDING,
                    // Not before this time (the wait after an edit; see debounceUntil()).
                    'next_retry_at' => $dueAt,
                ]);
            }
        }

        return $created;
    }

    public function needsWork(TranslationSource $source, string $locale): bool
    {
        $current = Translation::query()
            ->where('source_id', $source->id)
            ->where('locale', $locale)
            ->where('source_hash', $source->source_hash)
            ->exists();

        if ($current) {
            return false;
        }

        // Any earlier work for this English version (done, failed, waiting or turned down) counts.
        return ! TranslationRequest::query()
            ->where('source_id', $source->id)
            ->where('locale', $locale)
            ->where('source_version', $source->source_version)
            ->exists();
    }

    /**
     * Catches up after translation was switched off: English that changed while it
     * was off has no work waiting, so no review would ever appear. Queues work for
     * every field that already has a translation of older English. Fields never
     * translated are left to the backfill command, so this cannot start a big bill.
     *
     * @return list<TranslationRequest>
     */
    public function queueOutdated(): array
    {
        if (! self::ready() || ! $this->enabled()) {
            return [];
        }

        $created = [];

        TranslationSource::query()
            ->where('active', true)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('translations')
                ->whereColumn('translations.source_id', 'translation_sources.id')
                ->whereColumn('translations.source_hash', '!=', 'translation_sources.source_hash'))
            ->chunkById(100, function ($sources) use (&$created): void {
                foreach ($sources as $source) {
                    foreach ($this->queueMissing($source) as $request) {
                        $created[] = $request;
                    }
                }
            });

        return $created;
    }

    /**
     * An admin asks for a fresh suggestion, skipping saved memory (spec 3.6).
     */
    public function requestFresh(TranslationSource $source, string $locale): TranslationRequest
    {
        $request = DB::transaction(function () use ($source, $locale): TranslationRequest {
            TranslationRequest::query()
                ->where('source_id', $source->id)
                ->where('locale', $locale)
                ->whereIn('status', TranslationRequest::OPEN)
                ->update(['status' => TranslationRequest::SUPERSEDED, 'lease_token' => null]);

            $generation = TranslationRequest::query()
                ->where('source_id', $source->id)
                ->where('locale', $locale)
                ->where('source_version', $source->source_version)
                ->count() + 1;

            return TranslationRequest::query()->create([
                'generation_key' => $source->id.':'.$source->source_version.':'.$locale.':'.$generation,
                'source_id' => $source->id,
                'locale' => $locale,
                'source_version' => $source->source_version,
                'status' => TranslationRequest::PENDING,
                'force' => true,
            ]);
        });

        $this->dispatch([$request]);

        return $request;
    }

    /**
     * Cost: after an edit, translation waits a short time (config
     * translation.cost.debounce_seconds). Edits made in that time only move
     * the work on to the newest English (older work is superseded, never
     * sent), and texts saved together are sent together in one batched call.
     */
    public function debounceUntil(): ?\DateTimeInterface
    {
        // Without a real queue there is nothing to hold the work until then; it is translated at once.
        if ($this->runsInRequest()) {
            return null;
        }

        $seconds = (int) config('translation.cost.debounce_seconds', 0);

        return $seconds > 0 ? now()->addSeconds($seconds) : null;
    }

    /** True when jobs run straight away in the same PHP process (the "sync" queue). */
    public function runsInRequest(): bool
    {
        $connection = config('translation.queue.connection') ?: config('queue.default');

        return config('queue.connections.'.$connection.'.driver') === 'sync';
    }

    /**
     * Many requests at once (e.g. "Translate everything"). On a real queue they
     * are simply queued. Without one they would all run inside the page
     * request and hit PHP's time limit, so they run after the page has been
     * sent, with no time limit; work left unfinished is picked up again by the
     * scheduled translation:dispatch-pending run.
     *
     * @param  list<TranslationRequest>  $requests
     */
    public function dispatchInBackground(array $requests): void
    {
        // On the command line there is no time limit and nobody waiting for a page.
        if (! $this->runsInRequest() || app()->runningInConsole()) {
            $this->dispatch($requests);

            return;
        }

        $ids = array_values(array_map(fn (TranslationRequest $request) => $request->id, array_filter($requests, fn (TranslationRequest $request) => $request->exists)));

        app()->terminating(function () use ($ids): void {
            ignore_user_abort(true);
            @set_time_limit(0);

            foreach ($ids as $id) {
                GenerateTranslation::dispatchSync($id);
            }
        });
    }

    /** @param list<TranslationRequest> $requests */
    public function dispatch(array $requests): void
    {
        foreach ($requests as $request) {
            if (! $request->exists) {
                continue;
            }

            $job = GenerateTranslation::dispatch($request->id)
                ->onQueue(config('translation.queue.name', 'translations'))
                ->afterCommit();

            if ($request->next_retry_at !== null && $request->next_retry_at->isFuture()) {
                $job->delay($request->next_retry_at);
            }

            if ($connection = config('translation.queue.connection')) {
                $job->onConnection($connection);
            }
        }
    }

    private function deactivate(TranslationSource $source): void
    {
        DB::transaction(function () use ($source): void {
            $source->forceFill(['active' => false])->save();
            $this->supersedeOpenWork($source);
        });
    }

    /** Old suggestions and queued work for an earlier English version are dropped (not deleted). */
    private function supersedeOpenWork(TranslationSource $source): void
    {
        TranslationSuggestion::query()
            ->where('source_id', $source->id)
            ->where('status', TranslationSuggestion::PENDING)
            ->where(fn ($q) => $q->where('source_version', '!=', $source->source_version)->orWhereRaw('? = 0', [$source->active ? 1 : 0]))
            ->update(['status' => TranslationSuggestion::SUPERSEDED]);

        TranslationRequest::query()
            ->where('source_id', $source->id)
            ->whereIn('status', TranslationRequest::OPEN)
            ->where(fn ($q) => $q->where('source_version', '!=', $source->source_version)->orWhereRaw('? = 0', [$source->active ? 1 : 0]))
            ->update(['status' => TranslationRequest::SUPERSEDED, 'lease_token' => null]);
    }
}
