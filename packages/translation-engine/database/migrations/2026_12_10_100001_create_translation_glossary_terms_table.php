<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The glossary: words the translator must copy exactly as written
 * (brand, product and people's names). Edited in Admin > Translations > Glossary.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_glossary_terms', function (Blueprint $table): void {
            $table->id();
            $table->string('term', 100)->unique();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Start with the project's own words from config/translation.php ('glossary'). The engine ships none.
        $now = now();
        $terms = array_values(array_unique(array_filter(array_map('strval', (array) config('translation.glossary', [])))));

        $terms !== [] && DB::table('translation_glossary_terms')->insert(array_map(fn (string $term) => [
            'term' => $term,
            'note' => null,
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $terms));
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_glossary_terms');
    }
};
