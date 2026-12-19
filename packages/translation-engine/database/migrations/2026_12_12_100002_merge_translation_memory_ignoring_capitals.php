<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * For Bangla and Chinese (no capital letters) the saved-translation memory now
 * ignores capitals in the English, so "Testimonials" and "TESTIMONIALS" share
 * one entry. This merges the entries that were saved separately.
 *
 * Same rules as the previous merge: identical translations are merged (their
 * reuse counts added up); a different, hand-checked translation is kept but
 * switched off.
 */
return new class extends Migration
{
    private const CASELESS = ['bn', 'zh-CN'];

    public function up(): void
    {
        $groups = [];

        foreach (DB::table('translation_memory')->orderBy('id')->cursor() as $row) {
            $hash = in_array($row->target_locale, self::CASELESS, true) ? hash('sha256', mb_strtolower($row->source_text)) : $row->source_hash;
            $groups[$row->source_locale.'|'.$row->target_locale.'|'.$hash.'|'.$row->format][] = [$row, $hash];
        }

        foreach ($groups as $entries) {
            $rows = array_column($entries, 0);
            $hash = $entries[0][1];

            // The one to keep: in use, real (not demo), most used, then the oldest.
            usort($rows, fn ($a, $b) => [(int) $b->reusable, (int) ($b->provider !== 'fake'), (int) $b->hit_count, $a->id]
                <=> [(int) $a->reusable, (int) ($a->provider !== 'fake'), (int) $a->hit_count, $b->id]);

            $keeper = $rows[0];
            $newKey = hash('sha256', json_encode([
                'source_locale' => $keeper->source_locale,
                'target_locale' => $keeper->target_locale,
                'source_hash' => $hash,
                'format' => $keeper->format,
            ], JSON_THROW_ON_ERROR));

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

            // A kept-but-off copy gets a key of its own, so the keeper can take the shared one.
            foreach ($others as $id) {
                DB::table('translation_memory')->where('id', $id)->update(['reusable' => false, 'memory_key' => hash('sha256', 'retired:'.$id)]);
            }

            if ($keeper->memory_key !== $newKey || $hits !== (int) $keeper->hit_count) {
                DB::table('translation_memory')->where('id', $keeper->id)->update(['memory_key' => $newKey, 'hit_count' => $hits]);
            }
        }
    }

    public function down(): void
    {
        // Merged entries cannot be split again.
    }
};
