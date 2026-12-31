<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Leave (release 1): setup, requests and the append-only balance ledger. Balances are sums of ledger rows. */
return new class extends Migration
{
    public function up(): void
    {
        $company = fn (Blueprint $t) => $t->foreignId('company_id')->constrained()->cascadeOnDelete();

        Schema::create('leave_types', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->string('code', 10);
            $t->string('name', 100);
            $t->string('payment', 10)->default('paid');
            $t->boolean('half_day')->default(true);
            $t->unsignedSmallInteger('notice_days')->default(0);
            $t->unsignedSmallInteger('evidence_after_days')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('holidays', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->date('date');
            $t->string('name', 100);
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('type', 10)->default('public');
            $t->boolean('is_published')->default(false);
            $t->timestamps();
            $t->index(['company_id', 'date']);
        });

        Schema::create('work_schedules', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->string('name', 100);
            $t->string('country')->nullable();
            $t->json('days');
            $t->string('start_time', 5)->default('09:00');
            $t->string('end_time', 5)->default('18:00');
            $t->unsignedSmallInteger('break_minutes')->default(60);
            $t->unsignedSmallInteger('grace_minutes')->default(10);
            $t->string('timezone', 50)->default('Asia/Dhaka');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('leave_plans', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->string('name', 100);
            $t->date('effective_from');
            $t->string('status', 10)->default('draft');
            $t->timestamps();
        });

        Schema::create('leave_rules', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('leave_plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $t->decimal('annual_days', 5, 1)->nullable(); // null = no quota
            $t->string('accrual', 10)->default('annual');
            $t->boolean('prorate')->default(true);
            $t->decimal('carry_limit', 5, 1)->default(0);
            $t->boolean('count_off_days')->default(false);
            $t->boolean('allow_backdated')->default(false);
            $t->decimal('max_days', 5, 1)->nullable();
            $t->boolean('cancellable')->default(true);
            $t->timestamps();
            $t->unique(['leave_plan_id', 'leave_type_id']);
        });

        Schema::create('leave_assignment_rules', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('leave_plan_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('priority')->default(0);
            $t->string('employment_type')->nullable();
            $t->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('country')->nullable();
            $t->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('min_service_months')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('leave_enrollments', function (Blueprint $t) use ($company) { // HR overrides only
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('leave_plan_id')->constrained()->cascadeOnDelete();
            $t->string('reason');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $t->foreignId('leave_plan_id')->nullable()->constrained()->nullOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->boolean('half_day')->default(false);
            $t->decimal('days', 5, 1);
            $t->json('charged_dates');
            $t->text('reason');
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name')->nullable();
            $t->string('status', 15)->default('pending');
            $t->timestamp('waiting_since')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status']);
            $t->index(['employee_id', 'start_date']);
        });

        Schema::create('balance_adjustments', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $t->unsignedSmallInteger('year');
            $t->decimal('days', 5, 1); // signed
            $t->string('reason', 500);
            $t->string('status', 10)->default('pending');
            $t->foreignId('maker_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('leave_ledger_entries', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $t->unsignedSmallInteger('year');
            $t->string('kind', 10);
            $t->decimal('days', 5, 1);
            $t->foreignId('leave_request_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('balance_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('unique_key', 100)->nullable()->unique(); // grants and accruals post once
            $t->timestamps();
            $t->index(['employee_id', 'leave_type_id', 'year']);
        });

        // Companies that already exist: give their built-in roles the new keys.
        foreach (['admin', 'line-manager', 'employee'] as $slug) {
            $def = config("access.roles.$slug");
            $new = array_values(array_filter($def['permissions'] ?? [], fn ($k) => str_starts_with($k, 'my_leave.') || str_starts_with($k, 'leave_') || str_starts_with($k, 'balance_')));
            foreach (DB::table('roles')->where('slug', $slug)->get() as $role) {
                $scopes = json_decode($role->scopes ?? '[]', true) ?: [];
                $scopes += array_intersect_key($def['scopes'] ?? [], ['leave_requests' => 1, 'leave_balances' => 1]);
                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_unique([...json_decode($role->permissions ?? '[]', true), ...$new]))),
                    'scopes' => $scopes ? json_encode($scopes) : $role->scopes,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['leave_ledger_entries', 'balance_adjustments', 'leave_requests', 'leave_enrollments', 'leave_assignment_rules', 'leave_rules', 'leave_plans', 'work_schedules', 'holidays', 'leave_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
