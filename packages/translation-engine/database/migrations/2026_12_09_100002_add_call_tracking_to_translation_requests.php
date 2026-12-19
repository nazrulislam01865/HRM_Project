<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each piece of work keeps the tracking ID of its API call and the kind of
 * error it ended with. (Sites that had these columns from the API gateway's
 * first migration already have them; nothing is changed there.)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('translation_requests', 'correlation_id')) {
            return;
        }

        Schema::table('translation_requests', function (Blueprint $table): void {
            $table->string('correlation_id', 36)->nullable()->after('generation_key');
            $table->string('error_category', 40)->nullable()->after('error');
            $table->index('correlation_id');
        });
    }

    public function down(): void
    {
        Schema::table('translation_requests', function (Blueprint $table): void {
            $table->dropIndex(['correlation_id']);
            $table->dropColumn(['correlation_id', 'error_category']);
        });
    }
};
