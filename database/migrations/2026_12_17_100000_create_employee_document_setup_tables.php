<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Document setup (Master Data → Document):
 *  - employee_document_types: the documents employees can be asked to upload (résumé, proof of address, …).
 *  - document_requirements: per role, whether each document is mandatory, optional or not needed.
 *    scope "all" is the default for everyone; an access role or a job position can override it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_document_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // Built-in types keep a fixed key that matches where their files are stored (resume, address_proof).
            $table->string('key', 50);
            $table->string('instructions', 500)->nullable();
            $table->boolean('allows_multiple')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'key']);
            $table->unique(['company_id', 'name']);
        });

        Schema::create('document_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_document_type_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type', 20); // all | role | position
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('requirement', 20); // mandatory | optional | not_needed
            $table->timestamps();
            $table->unique(['employee_document_type_id', 'scope_type', 'scope_id'], 'document_requirements_unique');
            $table->index(['company_id', 'scope_type', 'scope_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_requirements');
        Schema::dropIfExists('employee_document_types');
    }
};
