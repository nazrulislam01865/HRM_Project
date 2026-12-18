<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Dynamic approval routing: each workflow says WHO approves by type (reporting manager, second-level manager,
| department head, specific employee, system role, HR representative), not by a fixed person or role.
| approval_assignments records who a given request was routed to, so only that person (or their delegate) can decide it.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('workflow', 40);
            $table->string('approver_type', 30);
            $table->foreignId('approver_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('fallback_type', 30)->nullable();
            $table->foreignId('fallback_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('fallback_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->boolean('reassign_pending')->default(true);   // when the reporting manager changes, waiting requests follow the new manager
            $table->timestamps();
            $table->unique(['company_id', 'workflow']);
        });

        Schema::create('approval_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('workflow', 40);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();   // the requester
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pool', 10)->nullable();                // role = anyone holding role_id, hr = anyone holding the approve permission
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('resolved_as', 30);                     // the approver type that produced this
            $table->boolean('used_fallback')->default(false);
            $table->string('status', 12)->default('pending');      // pending, approved, rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->json('history')->nullable();                   // earlier approvers when reassigned
            $table->timestamps();
            $table->index(['company_id', 'status']);
            $table->index(['workflow', 'subject_id']);
            $table->index('approver_id');
        });

        $add = ['approval_rules.view', 'approval_rules.update'];
        foreach (DB::table('roles')->where('slug', 'admin')->get() as $role) {
            $keys = array_values(array_unique([...json_decode($role->permissions ?? '[]', true), ...$add]));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($keys)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_assignments');
        Schema::dropIfExists('approval_rules');
    }
};
