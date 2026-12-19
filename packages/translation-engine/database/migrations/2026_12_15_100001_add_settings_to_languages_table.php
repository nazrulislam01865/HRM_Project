<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything about a language is kept on its row, so a new language needs no
 * code change: address slug, writing system (direction comes from it), the
 * html lang value, button label, how the translator is told the language,
 * digits and font. Languages already there get the values from the catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('languages', function (Blueprint $table): void {
            $table->string('slug', 20)->nullable()->after('native_name');
            $table->string('script', 4)->nullable()->after('slug');
            $table->string('html_lang', 20)->nullable()->after('script');
            $table->string('short_label', 12)->nullable()->after('html_lang');
            $table->string('prompt_name', 120)->nullable()->after('short_label');
            $table->string('digits', 10)->default('latn')->after('prompt_name');
            $table->string('font_family', 80)->nullable()->after('digits');
            $table->unique('slug');
        });

        $catalogue = require __DIR__.'/../../resources/catalogue/languages.php';

        foreach (DB::table('languages')->get(['id', 'code']) as $row) {
            $entry = $catalogue[$row->code] ?? null;

            if ($entry === null) {
                continue;
            }

            DB::table('languages')->where('id', $row->id)->update([
                'slug' => $entry['slug'],
                'script' => $entry['script'],
                'html_lang' => $entry['html'] ?? $row->code,
                'short_label' => $entry['short'],
                'prompt_name' => $entry['prompt'],
                'digits' => $entry['digits'],
                'font_family' => $entry['font'],
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('languages', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'script', 'html_lang', 'short_label', 'prompt_name', 'digits', 'font_family']);
        });
    }
};
