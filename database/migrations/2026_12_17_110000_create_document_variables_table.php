<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom template variables ({{probation_period}}, {{bank_account}}, …) saved once per company so they
 * can be found and reused in other templates. Each says where its value comes from: HR types it when
 * assigning, or it is read from a field of the employee's record / profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_variables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('label', 100);
            $table->string('source', 20)->default('input'); // input | profile
            $table->string('profile_field', 60)->nullable();
            $table->string('default_value', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_variables');
    }
};
