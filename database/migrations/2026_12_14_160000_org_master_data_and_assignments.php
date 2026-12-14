<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('company_id')->constrained('departments')->nullOnDelete();
            $table->text('description')->nullable()->after('name');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('grade_id')->nullable()->after('position_id')->constrained('grades')->nullOnDelete();
        });

        Schema::create('document_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        // Every existing company starts with the categories that were previously fixed in the code.
        $defaults = ['Offer letter', 'Employment contract', 'Legal agreement', 'Company policy', 'Appointment letter', 'Policy acknowledgment', 'Other'];
        $now = now();
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            DB::table('document_categories')->insert(array_map(
                fn ($name) => ['company_id' => $companyId, 'name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                $defaults
            ));
        }

        Schema::create('employee_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('action_type', 20); // onboarding, promotion, transfer
            $table->date('effective_date');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->json('before')->nullable(); // names before the change
            $table->json('after')->nullable();  // names after the change
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_assignments');
        Schema::dropIfExists('document_categories');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grade_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('description');
        });
    }
};
