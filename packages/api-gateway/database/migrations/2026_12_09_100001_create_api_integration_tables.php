<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared tables for outside APIs (ITQAN API Integration Standard v2.0):
 * - api_integrations: one row per API. On/off switch, owner, alert email,
 *   budget, prices, health and the circuit breaker. Never holds a key.
 * - api_call_logs: every call and every retry, with a tracking ID, time
 *   taken, tokens and cost. Never holds keys or the text that was sent.
 * - api_setting_changes: who changed which setting, from what to what.
 * Translation work also gets a tracking ID and an error category.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_integrations', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 120);
            $table->string('provider', 60);
            $table->boolean('enabled')->default(true);
            $table->string('owner_name', 120)->nullable();
            $table->string('alert_email', 190)->nullable();
            $table->decimal('monthly_budget_usd', 10, 2)->nullable();
            $table->decimal('input_price_per_million', 10, 4)->nullable();
            $table->decimal('output_price_per_million', 10, 4)->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('circuit_open_until')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('api_call_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('integration_key', 60);
            $table->string('operation', 40);
            $table->string('correlation_id', 36);
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->string('outcome', 20); // success, retrying, failed, blocked
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error_category', 40)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->decimal('cost_usd', 12, 6)->nullable();
            $table->string('reference', 120)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['integration_key', 'created_at']);
            $table->index('correlation_id');
        });

        Schema::create('api_setting_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('integration_key', 60);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('field', 60);
            $table->string('old_value', 255)->nullable();
            $table->string('new_value', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['integration_key', 'created_at']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('api_setting_changes');
        Schema::dropIfExists('api_call_logs');
        Schema::dropIfExists('api_integrations');
    }
};
