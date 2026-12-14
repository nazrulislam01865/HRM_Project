<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('employee_code');
            $table->string('display_name');
            $table->string('work_email');
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('position_id')->constrained()->restrictOnDelete();
            $table->date('join_date');
            $table->string('work_country');
            $table->string('office_city');
            $table->string('employment_type');
            $table->foreignId('reporting_manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('office_site')->nullable();
            $table->string('work_arrangement');
            $table->string('work_phone')->nullable();
            $table->unsignedSmallInteger('profile_deadline_days')->default(5);
            $table->string('status')->default('pre_join');
            $table->timestamps();

            $table->unique(['company_id', 'employee_code']);
            $table->unique(['company_id', 'work_email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
