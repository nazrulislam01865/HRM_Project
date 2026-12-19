<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Facades\DB;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationRevision;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Models\TranslationSuggestion;

/**
 * Admin decisions on translations (spec 3.5–3.6). Each language is decided
 * on its own. A decision made on out-of-date information (the English or the
 * published text changed meanwhile) is refused with a TranslationConflict.
 */
class TranslationApprovalService
{
    public function __construct(private readonly TranslationValidator $validator) {}

    /** Accept & Replace, or Edit & Replace when $editedValue is given. */
    public function accept(TranslationSuggestion $suggestion, ?int $userId, ?string $editedValue = null): Translation
    {
        return DB::transaction(function () use ($suggestion, $userId, $editedValue): Translation {
            [$source, $suggestion, $published] = $this->lockForReview($suggestion);

            $value = $editedValue !== null ? $this->clean($editedValue) : $suggestion->value;

            if ($editedValue !== null) {
                $this->assertValid($source, $value, $suggestion->locale);
            }

            $translation = $this->publish(
                $source,
                $suggestion->locale,
                $value,
                $editedValue !== null ? 'manual' : $suggestion->origin,
                $userId,
                $published
            );

            $suggestion->forceFill([
                'status' => $editedValue !== null ? TranslationSuggestion::EDITED : TranslationSuggestion::ACCEPTED,
                'final_value' => $value,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ])->save();

            return $translation;
        });
    }

    /**
     * Keep Existing: the live text stays and counts as checked for the new
     * English. The suggestion is closed and is not made again.
     */
    public function keepExisting(TranslationSuggestion $suggestion, ?int $userId): void
    {
        DB::transaction(function () use ($suggestion, $userId): void {
            [$source, $suggestion, $published] = $this->lockForReview($suggestion);

            if ($published) {
                $published->forceFill([
                    'source_hash' => $source->source_hash,
                    'source_version' => $source->source_version,
                    'source_text' => $source->source_text,
                    'updated_by' => $userId,
                ])->save();
            }

            $suggestion->forceFill([
                'status' => TranslationSuggestion::REJECTED,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ])->save();
        });
    }

    /** An admin writes the translation directly. $expectedRevision guards against two admins editing at once. */
    public function saveManual(TranslationSource $source, string $locale, string $value, ?int $expectedRevision, ?int $userId): Translation
    {
        return DB::transaction(function () use ($source, $locale, $value, $expectedRevision, $userId): Translation {
            $source = TranslationSource::query()->lockForUpdate()->findOrFail($source->id);
            $published = Translation::query()->where('source_id', $source->id)->where('locale', $locale)->lockForUpdate()->first();

            if (($published?->revision) !== $expectedRevision) {
                throw new TranslationConflict('Someone else changed this translation while you were editing. Reload the page and try again.');
            }

            $value = $this->clean($value);
            $this->assertValid($source, $value, $locale);

            $translation = $this->publish($source, $locale, $value, 'manual', $userId, $published);

            // Waiting suggestions were made against the old text; they no longer apply.
            TranslationSuggestion::query()
                ->where('source_id', $source->id)
                ->where('locale', $locale)
                ->where('status', TranslationSuggestion::PENDING)
                ->update(['status' => TranslationSuggestion::SUPERSEDED]);

            return $translation;
        });
    }

    /** Puts an older version back live, as a new revision (history is never rewritten). */
    public function restore(TranslationRevision $revision, ?int $userId): Translation
    {
        return DB::transaction(function () use ($revision, $userId): Translation {
            $translation = Translation::query()->lockForUpdate()->findOrFail($revision->translation_id);

            if ($revision->archived_at === null) {
                throw new TranslationConflict('That version is already the live one.');
            }

            $translation->revisions()->whereNull('archived_at')->update(['archived_at' => now()]);

            $next = $translation->revision + 1;
            $translation->forceFill([
                'value' => $revision->value,
                'source_hash' => $revision->source_hash,
                'source_version' => $revision->source_version,
                'source_text' => $revision->source_text,
                'revision' => $next,
                'origin' => 'restored',
                'updated_by' => $userId,
                'published_at' => now(),
            ])->save();

            TranslationRevision::query()->create([
                'translation_id' => $translation->id,
                'revision' => $next,
                'value' => $revision->value,
                'source_hash' => $revision->source_hash,
                'source_version' => $revision->source_version,
                'source_text' => $revision->source_text,
                'origin' => 'restored',
                'changed_by' => $userId,
            ]);

            TranslationSuggestion::query()
                ->where('source_id', $translation->source_id)
                ->where('locale', $translation->locale)
                ->where('status', TranslationSuggestion::PENDING)
                ->update(['status' => TranslationSuggestion::SUPERSEDED]);

            return $translation;
        });
    }

    /** @return array{0:TranslationSource,1:TranslationSuggestion,2:?Translation} */
    private function lockForReview(TranslationSuggestion $suggestion): array
    {
        // Always source first, then translation, then suggestion: the same order as the worker.
        $source = TranslationSource::query()->lockForUpdate()->findOrFail($suggestion->source_id);
        $published = Translation::query()->where('source_id', $source->id)->where('locale', $suggestion->locale)->lockForUpdate()->first();
        $suggestion = TranslationSuggestion::query()->lockForUpdate()->findOrFail($suggestion->id);

        if ($suggestion->status !== TranslationSuggestion::PENDING) {
            throw new TranslationConflict('This suggestion was already decided or replaced. Reload the page.');
        }

        if ($suggestion->source_version !== $source->source_version) {
            throw new TranslationConflict('The English changed again while you were reviewing. Please review the newest suggestion.');
        }

        if (($published?->revision) !== $suggestion->base_revision) {
            throw new TranslationConflict('The published translation changed while you were reviewing. Reload the page and review again.');
        }

        return [$source, $suggestion, $published];
    }

    private function publish(TranslationSource $source, string $locale, string $value, string $origin, ?int $userId, ?Translation $published): Translation
    {
        if ($published) {
            $published->revisions()->whereNull('archived_at')->update(['archived_at' => now()]);
            $next = $published->revision + 1;
        } else {
            $next = 1;
        }

        $translation = $published ?? new Translation(['source_id' => $source->id, 'locale' => $locale]);
        $translation->forceFill([
            'value' => $value,
            'source_hash' => $source->source_hash,
            'source_version' => $source->source_version,
            'source_text' => $source->source_text,
            'revision' => $next,
            'origin' => $origin,
            'updated_by' => $userId,
            'published_at' => now(),
        ])->save();

        TranslationRevision::query()->create([
            'translation_id' => $translation->id,
            'revision' => $next,
            'value' => $value,
            'source_hash' => $source->source_hash,
            'source_version' => $source->source_version,
            'source_text' => $source->source_text,
            'origin' => $origin,
            'changed_by' => $userId,
        ]);

        return $translation;
    }

    private function clean(string $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    private function assertValid(TranslationSource $source, string $value, string $locale): void
    {
        $problems = $this->validator->problems($source->source_text, $value, $source->content_format, $locale);

        // A person has the final say on wording, length and keeping a word in English;
        // only structure problems (lines, marks, links, placeholders, unsafe HTML) block a manual edit.
        $problems = array_values(array_filter($problems, fn (string $p) => ! str_starts_with($p, 'Its length') && ! str_starts_with($p, 'It does not look like')));

        if ($problems !== []) {
            throw new TranslationConflict(implode(' ', $problems));
        }
    }
}
