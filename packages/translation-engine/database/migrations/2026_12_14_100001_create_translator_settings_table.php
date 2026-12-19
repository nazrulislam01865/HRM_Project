<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an admin chooses in Admin > Translations > Translator: on/off, which
 * service, the model and the API key. One row for the main translator and one
 * for the backup. A value saved here wins over .env; an empty one falls back to
 * .env. The key is stored encrypted and is never shown again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translator_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('slot', 20)->unique(); // primary | fallback
            $table->boolean('enabled')->nullable(); // primary only; null = TRANSLATION_ENABLED in .env
            $table->string('service', 20)->nullable(); // primary: openai | compatible | demo; fallback: none | compatible
            $table->string('name', 60)->nullable(); // backup only: short name saved with its translations
            $table->string('api_url', 300)->nullable();
            $table->string('model', 120)->nullable();
            $table->text('api_key')->nullable(); // encrypted
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translator_settings');
    }
};
