<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Removes the leftover copies the two earlier merges switched off.
 *
 * Memory only holds machine translations (a translation written by hand is
 * kept on the translation itself, with its history), so a copy that can never
 * be found again is just clutter. A copy is a leftover when it is switched off
 * AND its key is not the key the site looks it up by now. An entry an admin
 * switched off with "Stop reusing" keeps its real key, so it is never touched.
 */
return new class extends Migration
{
    private const CASELESS = ['bn', 'zh-CN'];

    public function up(): void
    {
        $remove = [];

        foreach (DB::table('translation_memory')->where('reusable', false)->orderBy('id')->cursor() as $row) {
            $hash = in_array($row->target_locale, self::CASELESS, true) ? hash('sha256', mb_strtolower($row->source_text)) : $row->source_hash;
            $currentKey = hash('sha256', json_encode([
                'source_locale' => $row->source_locale,
                'target_locale' => $row->target_locale,
                'source_hash' => $hash,
                'format' => $row->format,
            ], JSON_THROW_ON_ERROR));

            if ($row->memory_key !== $currentKey) {
                $remove[] = $row->id;
            }
        }

        foreach (array_chunk($remove, 200) as $ids) {
            DB::table('translation_memory')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        // Deleted leftovers cannot be restored.
    }
};
