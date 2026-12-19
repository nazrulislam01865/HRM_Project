<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Translation memory no longer depends on where a text appears (only on the
 * exact English, the language and the text type), so "Testimonials" in the
 * menu, footer and a screen-reader label share one saved translation.
 *
 * Older entries were saved one per place. This gives each group of the same
 * text one entry under the new key and removes the identical copies. A copy
 * with a different translation (checked by hand) is kept but switched off, so
 * nothing written by a person is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        $groups = [];

        foreach (DB::table('translation_memory')->orderBy('id')->cursor() as $row) {
            $groups[$row->source_locale.'|'.$row->target_locale.'|'.$row->source_hash.'|'.$row->format][] = $row;
        }

        foreach ($groups as $rows) {
            // The one to keep: in use, real (not demo), most used, then the oldest.
            usort($rows, fn ($a, $b) => [(int) $b->reusable, (int) ($b->provider !== 'fake'), (int) $b->hit_count, $a->id]
                <=> [(int) $a->reusable, (int) ($a->provider !== 'fake'), (int) $a->hit_count, $b->id]);
            // (the comparison above puts the best first; ids ascending breaks ties)
            $keeper = $rows[0];
            $hits = (int) $keeper->hit_count;
            $others = [];

            foreach (array_slice($rows, 1) as $row) {
                if ($row->value === $keeper->value) {
                    $hits += (int) $row->hit_count;
                    DB::table('translation_memory')->where('id', $row->id)->delete();
                } else {
                    $others[] = $row->id;
                }
            }

            DB::table('translation_memory')->whereIn('id', $others)->update(['reusable' => false]);
            DB::table('translation_memory')->where('id', $keeper->id)->update([
                'memory_key' => $this->key($keeper->source_locale, $keeper->target_locale, $keeper->source_hash, $keeper->format),
                'hit_count' => $hits,
            ]);
        }
    }

    public function down(): void
    {
        // Merged entries cannot be split again; the keys of the old scheme are not kept.
    }

    /** Same as TranslationMemoryService::keyFor(), copied so this migration never changes. */
    private function key(string $sourceLocale, string $targetLocale, string $sourceHash, string $format): string
    {
        return hash('sha256', json_encode([
            'source_locale' => $sourceLocale,
            'target_locale' => $targetLocale,
            'source_hash' => $sourceHash,
            'format' => $format,
        ], JSON_THROW_ON_ERROR));
    }
};
