<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Reporting lines (secondary manager, effective date, history), department heads, approval delegation,
| and SLA / auto-escalation policies. Existing data is untouched.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('secondary_manager_id')->nullable()->after('reporting_manager_id')->constrained('employees')->nullOnDelete();
            $table->date('reporting_effective_date')->nullable()->after('secondary_manager_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->string('location', 120)->nullable()->after('description');
            $table->foreignId('head_id')->nullable()->after('location')->constrained('employees')->nullOnDelete();
            $table->foreignId('backup_head_id')->nullable()->after('head_id')->constrained('employees')->nullOnDelete();
            $table->boolean('sync_approvals')->default(true)->after('backup_head_id');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->json('approval_settings')->nullable();
        });

        Schema::create('reporting_line_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('primary_manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('secondary_manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('effective_date');
            $table->text('reason')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'employee_id']);
        });

        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('scope', 40)->default('all'); // all, or one workflow key from config/approvals.php
            $table->boolean('sync_leave')->default(false);
            $table->boolean('notify')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('sla_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('workflow', 40);             // key from config/approvals.php
            $table->string('step', 120);                // e.g. Level 1: Direct Line Manager
            $table->unsignedSmallInteger('threshold_hours');
            $table->unsignedSmallInteger('reminder_hours')->nullable();
            $table->string('escalate_to', 20);          // hod, backup_hod, hr
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'workflow']);
        });

        Schema::create('sla_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('policy_id')->nullable()->constrained('sla_policies')->nullOnDelete();
            $table->string('workflow', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('type', 20);                 // reminder, escalated
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['policy_id', 'workflow', 'subject_id', 'type']);
        });

        // Existing Admin roles get the new screens (view-level for the SLA policy; Super Admin already has everything).
        $add = ['reporting_lines.view', 'reporting_lines.update', 'delegations.view', 'delegations.create', 'delegations.update', 'sla.view'];
        foreach (DB::table('roles')->where('slug', 'admin')->get() as $role) {
            $keys = array_values(array_unique([...json_decode($role->permissions ?? '[]', true), ...$add]));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($keys)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sla_events');
        Schema::dropIfExists('sla_policies');
        Schema::dropIfExists('approval_delegations');
        Schema::dropIfExists('reporting_line_changes');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('approval_settings'));
        Schema::table('departments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('head_id');
            $t->dropConstrainedForeignId('backup_head_id');
            $t->dropColumn(['location', 'sync_approvals']);
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->dropConstrainedForeignId('secondary_manager_id');
            $t->dropColumn('reporting_effective_date');
        });
    }
};
