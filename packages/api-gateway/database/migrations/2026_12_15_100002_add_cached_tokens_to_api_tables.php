<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prompt caching: AI APIs bill input tokens they have seen recently (the same
 * beginning of a prompt) at a lower price. The log keeps how many input tokens
 * were cached, and each API can have its own price for them, so the cost shown
 * is the cost billed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_integrations', function (Blueprint $table): void {
            $table->decimal('cached_input_price_per_million', 10, 4)->nullable()->after('input_price_per_million');
        });

        Schema::table('api_call_logs', function (Blueprint $table): void {
            $table->unsignedInteger('cached_input_tokens')->nullable()->after('input_tokens');
        });
    }

    public function down(): void
    {
        Schema::table('api_call_logs', fn (Blueprint $table) => $table->dropColumn('cached_input_tokens'));
        Schema::table('api_integrations', fn (Blueprint $table) => $table->dropColumn('cached_input_price_per_million'));
    }
};
