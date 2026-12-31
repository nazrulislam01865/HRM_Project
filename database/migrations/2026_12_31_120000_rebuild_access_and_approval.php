<?php

use App\Models\ApprovalAssignment;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Services\ApprovalRouting;
use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Access and approval, rebuilt: roles hold actions with a data scope each, plus field access; approvals belong to one of
| 14 processes. The old role settings, role assignments and workflow settings are replaced, and kept in access_backups
| so that down() can put them back. Employees, logins, leave, attendance and requests are not touched.
*/
return new class extends Migration
{
    /** Technical workflow => the process its waiting requests belong to. */
    private const PROCESSES = ['profile_changes' => 'personal_change', 'leave_requests' => 'leave', 'balance_adjustments' => 'balance_adjustment',
        'attendance_corrections' => 'attendance_correction', 'wfh_requests' => 'attendance_regularization'];

    private const OLD_NAMES = ['super-admin' => ['Super Admin', 'Super Administrator'], 'admin' => ['Admin', 'HR Administrator']];

    private const TABLES = ['roles', 'user_roles', 'role_changes', 'approval_rules', 'approval_rule_versions', 'approval_delegations'];

    public function up(): void
    {
        Schema::create('access_backups', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40);
            $table->unsignedBigInteger('source_id');
            $table->json('data');
            $table->timestamp('created_at')->nullable();
            $table->index(['source', 'source_id']);
        });
        foreach (self::TABLES as $name) {
            foreach (DB::table($name)->orderBy('id')->get() as $row) {
                DB::table('access_backups')->insert(['source' => $name, 'source_id' => $row->id, 'data' => json_encode($row), 'created_at' => now()]);
            }
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->json('grants')->nullable();                   // "<item>.<action>" => data scope (config/access_catalog.php)
            $table->json('fields')->nullable();                   // field group => view, edit, self only
            $table->unsignedInteger('version')->default(1);
        });
        Schema::create('role_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['role_id', 'version']);
        });
        Schema::table('user_roles', function (Blueprint $table) {
            $table->json('scope_custom')->nullable();             // chosen departments, offices or people of the assignment scope
        });
        Schema::table('approval_rules', function (Blueprint $table) {
            $table->string('mode', 10)->default('approval');      // approval, direct (no approval needed) or disabled
            $table->boolean('is_published')->default(true);
            $table->json('settings')->nullable();                 // who it applies to, from when, safeguards
            $table->dropColumn(['required', 'skip_duplicate', 'reassign_pending']);
        });
        Schema::table('approval_assignments', function (Blueprint $table) {
            $table->string('process', 40)->nullable()->index();
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('settings')->nullable();                 // the safeguards as they were when the request was sent
            $table->json('approvals')->nullable();                // who already agreed, where every member has to
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('employee_id')->nullable()->change();
        });
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->json('processes')->nullable();                // null = all
            $table->string('reason', 500)->nullable();
        });
        Schema::create('process_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('process', 40);
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->cascadeOnDelete();
            $table->unsignedBigInteger('subject_id')->nullable(); // the plan, policy or violation it is about
            $table->string('subject_key', 60)->nullable();        // or the month
            $table->string('title');
            $table->json('payload')->nullable();
            $table->string('status', 12)->default('pending');
            $table->string('decision_note', 1000)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'process', 'status']);
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->string('office_city')->nullable();
            $table->string('status', 12)->default('applied');     // scheduled until its effective date
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreignId('replaces_id')->nullable()->constrained('leave_requests')->nullOnDelete();
        });

        $this->replaceRoles();
        $this->replaceAssignments();

        // Role requests no longer wait for a second Super Admin: whoever still needs one is asked for again.
        foreach (['user_roles', 'role_changes'] as $name) {
            DB::table($name)->where('status', 'pending')->update(['status' => 'withdrawn', 'decision_note' => 'Role changes need no second approval any more. Assign it again if it is still needed.']);
        }

        // The 14 processes start from their shipped setup (config/approvals.php); a workflow is stored once it is edited.
        DB::table('approval_rules')->delete();
        foreach (DB::table('approval_delegations')->where('scope', '!=', 'all')->get() as $d) {
            DB::table('approval_delegations')->where('id', $d->id)->update(['processes' => json_encode([self::PROCESSES[$d->scope] ?? $d->scope])]);
        }
        foreach (self::PROCESSES as $workflow => $process) {
            DB::table('approval_assignments')->where('workflow', $workflow)->update(['process' => $process]);
        }
        DB::statement("update approval_assignments set process = 'leave_cancel' from leave_requests where approval_assignments.workflow = 'leave_requests' and leave_requests.id = subject_id and leave_requests.status in ('cancel_pending', 'cancelled')");
        DB::statement("update approval_assignments set requester_id = maker_id from balance_adjustments where workflow = 'balance_adjustments' and balance_adjustments.id = subject_id");
        DB::statement('update approval_assignments set requester_id = employees.user_id from employees where employees.id = employee_id and requester_id is null');

        // Requests that nobody received yet (see 2026_12_24_100000) are routed now that every column exists.
        $routed = ApprovalAssignment::withoutGlobalScopes()->where('workflow', 'profile_changes')->pluck('subject_id');
        foreach (ProfileChangeRequest::withoutGlobalScopes()->where('status', 'pending')->whereNotIn('id', $routed)->get() as $request) {
            if ($employee = Employee::withoutGlobalScopes()->find($request->employee_id)) {
                app(ApprovalRouting::class)->assign('profile_changes', $request->id, $employee);
            }
        }
    }

    private function replaceRoles(): void
    {
        foreach (DB::table('roles')->get() as $row) {
            $shipped = config('access.roles')[$row->slug] ?? null;
            $setup = $shipped ? Access::defaultGrants($row->slug)
                : Access::fromPermissions(json_decode($row->permissions ?? '[]', true) ?: [], json_decode($row->scopes ?? 'null', true) ?? [], json_decode($row->custom_scope ?? 'null', true) ?? []);
            $update = $row->is_system
                ? ['permissions' => json_encode(Access::keys())]
                : ['grants' => json_encode($setup['grants']), 'fields' => json_encode($setup['fields']), 'permissions' => json_encode(array_keys(Access::opened($setup['grants'], $setup['fields']))),
                    'scopes' => null, 'custom_scope' => null];
            [$old, $new] = self::OLD_NAMES[$row->slug] ?? [null, null];
            if ($old === $row->name && ! DB::table('roles')->where('company_id', $row->company_id)->where('name', $new)->exists()) {
                $update['name'] = $new;
            }
            if ($shipped) {
                $update['description'] = $shipped['description'];
            }
            DB::table('roles')->where('id', $row->id)->update($update);
        }
        DB::table('companies')->pluck('id')->each(fn (int $id) => Role::ensureDefaults($id));
    }

    /** A scope set on an assignment now limits the role; it never widens it. HR and managers get the Employee role beside theirs. */
    private function replaceAssignments(): void
    {
        DB::table('user_roles')->where('scope', 'team')->update(['scope' => 'direct']);
        $people = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->join('employees', 'employees.user_id', '=', 'users.id')
            ->whereIn('roles.slug', ['hr-executive', 'department-manager', 'line-manager'])->get(['users.id', 'users.company_id']);
        foreach ($people as $user) {
            $employee = DB::table('roles')->where('company_id', $user->company_id)->where('slug', 'employee')->value('id');
            if ($employee && ! DB::table('user_roles')->where('user_id', $user->id)->where('role_id', $employee)->where('status', 'active')->exists()) {
                DB::table('user_roles')->insert(['company_id' => $user->company_id, 'user_id' => $user->id, 'role_id' => $employee, 'kind' => 'permanent', 'status' => 'active',
                    'starts_on' => today()->toDateString(), 'reason' => 'Self-service beside the main role', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Requests the old version does not know, and rows it cannot hold.
        DB::table('approval_assignments')->where('workflow', 'process_requests')->orWhereNull('employee_id')->delete();
        DB::table('leave_requests')->where('status', 'draft')->delete();
        DB::table('approval_rules')->delete();

        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('replaces_id'));
        Schema::dropIfExists('process_requests');
        DB::table('employee_assignments')->where('status', '!=', 'applied')->orWhereIn('action_type', ['manager', 'termination', 'rejoin'])->delete();
        DB::table('employees')->where('status', 'terminated')->update(['status' => 'active']);
        Schema::table('employee_assignments', fn (Blueprint $table) => $table->dropColumn(['office_city', 'status']));
        Schema::table('approval_delegations', fn (Blueprint $table) => $table->dropColumn(['processes', 'reason']));
        Schema::table('approval_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requester_id');
            $table->dropColumn(['process', 'settings', 'approvals', 'escalated_at', 'reminded_at']);
            $table->foreignId('employee_id')->nullable(false)->change();
        });
        Schema::table('approval_rules', function (Blueprint $table) {
            $table->dropColumn(['mode', 'is_published', 'settings']);
            $table->boolean('required')->default(true);
            $table->boolean('skip_duplicate')->default(true);
            $table->boolean('reassign_pending')->default(true);
        });
        Schema::table('user_roles', fn (Blueprint $table) => $table->dropColumn('scope_custom'));
        Schema::dropIfExists('role_versions');
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['grants', 'fields', 'version']));

        foreach (self::TABLES as $name) {
            foreach (DB::table('access_backups')->where('source', $name)->orderBy('id')->get() as $backup) {
                $row = json_decode($backup->data, true);
                if (in_array($name, ['approval_rules', 'approval_rule_versions'], true)) {
                    DB::table($name)->insert($row);
                } else {
                    DB::table($name)->where('id', $backup->source_id)->update(array_diff_key($row, ['id' => 1]));
                }
            }
        }
        // Roles made since then keep their people, with what they could do written as plain keys.
        DB::table('user_roles')->where('reason', 'Self-service beside the main role')->whereNotIn('id', DB::table('access_backups')->where('source', 'user_roles')->select('source_id'))->delete();
        Schema::dropIfExists('access_backups');
    }
};
