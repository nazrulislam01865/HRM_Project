<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The seven translation tables (spec 1.2). English stays in the existing
 * content tables; these only hold the registered English fields and their
 * Bangla / Chinese copies, history, memory, suggestions and work queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 60);
            $table->string('native_name', 60);
            $table->string('direction', 3)->default('ltr');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            // Make translations for this language (separate from showing it on the site).
            $table->boolean('auto_translate')->default(false);
            // Shown to visitors (/bn, /zh-cn). Used from step 4.
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('translation_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('source_type', 60);
            $table->string('source_key', 64);
            $table->string('field', 120);
            $table->longText('source_text');
            $table->char('source_hash', 64);
            $table->unsignedInteger('source_version')->default(1);
            $table->string('context_key', 80);
            $table->string('content_format', 20)->default('text');
            $table->boolean('active')->default(true);
            // Admin helpers: which page part it belongs to, and a readable name.
            $table->string('group_key', 80)->nullable();
            $table->string('label', 255)->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_key', 'field'], 'translation_sources_identity_unique');
            $table->index(['active', 'group_key']);
            $table->index('source_hash');
        });

        Schema::create('translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('translation_sources');
            $table->string('locale', 10);
            $table->longText('value');
            // The English this copy was written for (shows "outdated" when English changes).
            $table->char('source_hash', 64);
            $table->unsignedInteger('source_version');
            $table->longText('source_text')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('origin', 20);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->foreign('locale')->references('code')->on('languages');
            $table->unique(['source_id', 'locale']);
            $table->index('locale');
        });

        Schema::create('translation_memory', function (Blueprint $table): void {
            $table->id();
            $table->char('memory_key', 64)->unique();
            $table->longText('source_text');
            $table->char('source_hash', 64);
            $table->string('source_locale', 10);
            $table->string('target_locale', 10);
            $table->string('context_key', 80);
            $table->string('format', 20);
            $table->longText('value');
            $table->string('provider', 40);
            $table->string('model', 120)->nullable();
            $table->boolean('reusable')->default(true);
            $table->string('origin', 20);
            $table->json('provenance')->nullable();
            $table->unsignedInteger('hit_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['target_locale', 'source_hash']);
        });

        Schema::create('translation_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('translation_sources');
            $table->string('locale', 10);
            $table->char('source_hash', 64);
            $table->unsignedInteger('source_version');
            $table->longText('source_text');
            // The published revision this suggestion would replace.
            $table->unsignedInteger('base_revision')->nullable();
            $table->longText('value');
            $table->longText('final_value')->nullable();
            $table->string('origin', 20);
            $table->string('status', 20)->default('pending');
            $table->string('generation_ref', 191)->nullable()->unique();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->foreign('locale')->references('code')->on('languages');
            $table->index(['source_id', 'locale', 'status']);
            $table->index(['status', 'locale']);
        });

        Schema::create('translation_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('translation_id')->constrained('translations')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->longText('value');
            $table->char('source_hash', 64);
            $table->unsignedInteger('source_version');
            $table->longText('source_text')->nullable();
            $table->string('origin', 20);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            // Set when a newer revision replaced this one; null = the live one.
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['translation_id', 'revision']);
            $table->index('source_hash');
        });

        Schema::create('translation_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('generation_key', 191)->unique();
            $table->foreignId('source_id')->constrained('translation_sources');
            $table->string('locale', 10);
            $table->unsignedInteger('source_version');
            $table->char('memory_key', 64)->nullable();
            // pending, processing, completed, failed, superseded, cancelled
            $table->string('status', 20)->default('pending');
            // What a completed request did: published, suggested, unchanged
            $table->string('result', 20)->nullable();
            // Where the text came from: history, memory, ai, fake
            $table->string('result_origin', 20)->nullable();
            $table->boolean('force')->default(false);
            $table->unsignedInteger('attempts')->default(0);
            $table->string('lease_token', 64)->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->text('error')->nullable();
            $table->json('usage')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('locale')->references('code')->on('languages');
            $table->index(['status', 'next_retry_at']);
            $table->index(['source_id', 'locale', 'source_version']);
        });

        // The source language, so the admin works right after migrating. Other
        // languages are added in the admin (Translations > Languages).
        $source = (string) config('translation.source_locale', 'en');
        $entry = (require __DIR__.'/../../resources/catalogue/languages.php')[$source] ?? ['name' => $source, 'native' => $source];
        DB::table('languages')->insert([
            'code' => $source,
            'name' => $entry['name'],
            'native_name' => $entry['native'],
            'direction' => 'ltr',
            'is_default' => true,
            'is_active' => true,
            'auto_translate' => false,
            'is_public' => true,
            'sort_order' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_requests');
        Schema::dropIfExists('translation_revisions');
        Schema::dropIfExists('translation_suggestions');
        Schema::dropIfExists('translation_memory');
        Schema::dropIfExists('translations');
        Schema::dropIfExists('translation_sources');
        Schema::dropIfExists('languages');
    }
};
