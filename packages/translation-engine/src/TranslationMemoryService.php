<?php

namespace Itqan\TranslationEngine;

use Itqan\TranslationEngine\Models\TranslationMemory;
use Itqan\TranslationEngine\Models\TranslationSource;

/**
 * Permanent translation memory (spec 2.4–2.5): each exact English text, in
 * its context and format, is translated once per language and reused after.
 */
class TranslationMemoryService
{
    public function __construct(private readonly SharedMemory $shared) {}

    public static function sourceHash(string $text): string
    {
        return hash('sha256', $text);
    }

    /**
     * One saved translation per exact English text, language and text type
     * (plain text, lines, HTML...). Where the text appears on the page is NOT
     * part of it: "Testimonials" in the menu, the footer and a screen-reader
     * label share one translation (and one paid call). The place is still
     * sent to the translator as a hint the first time, and kept on the entry.
     * The same rule is used by the migration that merged the older entries.
     */
    public function key(TranslationSource $source, string $locale): string
    {
        return self::keyFor((string) config('translation.source_locale', 'en'), $locale, self::hashFor($source->source_text, $locale, $source->source_hash), $source->content_format);
    }

    /**
     * The text's fingerprint for matching. For a language without capital
     * letters (Bangla, Chinese) "Testimonials" and "TESTIMONIALS" give the same
     * translation, so capitals are ignored; for other languages they count.
     */
    public static function hashFor(string $text, string $locale, ?string $exactHash = null): string
    {
        if (app(Languages::class)->caseless($locale)) {
            return self::sourceHash(mb_strtolower($text));
        }

        return $exactHash ?? self::sourceHash($text);
    }

    public static function keyFor(string $sourceLocale, string $targetLocale, string $sourceHash, string $format): string
    {
        return hash('sha256', json_encode([
            'source_locale' => $sourceLocale,
            'target_locale' => $targetLocale,
            'source_hash' => $sourceHash,
            'format' => $format,
        ], JSON_THROW_ON_ERROR));
    }

    /** A saved translation that may be reused, or null. Demo text is only reused while the demo translator is on. */
    public function find(string $memoryKey): ?TranslationMemory
    {
        $query = TranslationMemory::query()
            ->where('memory_key', $memoryKey)
            ->where('reusable', true);

        if (config('translation.driver') !== 'fake') {
            $query->where('provider', '!=', 'fake');
        }

        if ($found = $query->first()) {
            return $found;
        }

        // Another project of the same client may have translated it already (shared memory, off by default).
        return $this->fromShared($memoryKey);
    }

    /** A shared translation, copied into this project's memory so it is found here from now on. */
    private function fromShared(string $memoryKey): ?TranslationMemory
    {
        $shared = $this->shared->find($memoryKey);

        if ($shared === null || TranslationMemory::query()->where('memory_key', $memoryKey)->exists()) {
            return null;
        }

        return TranslationMemory::query()->create([
            'memory_key' => $memoryKey,
            'source_text' => $shared->source_text,
            'source_hash' => self::sourceHash((string) $shared->source_text),
            'source_locale' => $shared->source_locale,
            'target_locale' => $shared->target_locale,
            'context_key' => 'shared',
            'format' => $shared->format,
            'value' => $shared->value,
            'provider' => $shared->provider,
            'model' => $shared->model,
            'reusable' => true,
            'origin' => 'shared',
            'provenance' => ['shared_from' => $shared->project, 'scope' => $this->shared->scope()],
        ]);
    }

    public function markUsed(TranslationMemory $memory): void
    {
        TranslationMemory::query()->whereKey($memory->id)->update([
            'hit_count' => $memory->hit_count + 1,
            'last_used_at' => now(),
        ]);
    }

    /**
     * Saves a new result. An existing entry is never overwritten (an admin may
     * have checked it); the existing one is returned instead.
     *
     * @param  array<string,mixed>  $provenance
     */
    public function remember(TranslationSource $source, string $locale, string $value, string $provider, ?string $model, array $provenance): TranslationMemory
    {
        $entry = TranslationMemory::query()->firstOrCreate(
            ['memory_key' => $this->key($source, $locale)],
            [
                'source_text' => $source->source_text,
                'source_hash' => $source->source_hash,
                'source_locale' => config('translation.source_locale', 'en'),
                'target_locale' => $locale,
                'context_key' => $source->context_key,
                'format' => $source->content_format,
                'value' => $value,
                'provider' => $provider,
                'model' => $model,
                'reusable' => true,
                'origin' => $provider === 'fake' ? 'fake' : 'ai',
                'provenance' => $provenance,
            ]
        );

        if ($entry->wasRecentlyCreated) {
            $this->shared->share($entry);
        }

        return $entry;
    }
}
