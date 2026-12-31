<?php

use App\Models\ApprovalAssignment;
use App\Models\Company;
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
| Three new built-in roles, field access, publish and monitoring permissions, a custom data scope, and approval
| workflows with several steps. Roles that already exist keep what they could do; only the HR Administrator changes:
| users, roles and workflow rules now belong to the Super Admin (who can tick them again on the role's page).
*/
return new class extends Migration
{
    private const NEW_ROLES = ['hr-executive', 'department-manager', 'auditor'];

    /** What the HR Administrator had by default of the branches handed over to the Super Admin (given back by down). */
    private const HANDED_OVER = ['users.view', 'users.update', 'roles.view', 'approval_rules.view', 'approval_rules.update'];

    private const ADDED = ['field_access.contact', 'field_access.employment', 'field_access.emergency', 'field_access.documents', 'field_access.signed_docs',
        'field_access.medical', 'templates.publish', 'leave_setup.publish', 'approval_monitoring.view', 'approval_monitoring.reassign', 'approval_monitoring.override'];

    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->json('custom_scope')->nullable();            // departments, offices and people of the "custom" data scope
        });
        Schema::table('approval_rules', function (Blueprint $table) {
            $table->json('steps')->nullable();                   // null = the single approver columns of this table
            $table->json('cases')->nullable();                   // other steps for some requests (long leave, a department...)
            $table->boolean('required')->default(true);          // false = approved automatically
            $table->boolean('skip_duplicate')->default(true);    // nobody is asked twice about the same request
            $table->json('draft')->nullable();                   // edited but not published
            $table->unsignedInteger('version')->default(1);
        });
        Schema::create('approval_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approval_rule_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->string('note')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['approval_rule_id', 'version']);
        });
        Schema::table('approval_assignments', function (Blueprint $table) {
            $table->unsignedSmallInteger('step')->default(1);
            $table->json('route')->nullable();                   // the steps as they were when the request was sent
            $table->string('note', 1000)->nullable();            // what the approver wrote
            $table->string('info_question', 1000)->nullable();   // the approver asks the employee something first
            $table->string('info_reply', 1000)->nullable();
            $table->timestamp('info_asked_at')->nullable();
        });

        $this->updateRoles();
        Company::query()->pluck('id')->each(fn (int $id) => Role::ensureDefaults($id));

        // Requests that nobody received yet (see 2026_12_24_100000) are routed once every column exists (2026_12_31_120000 on a new install).
        if (! Schema::hasColumn('approval_assignments', 'process')) {
            return;
        }
        $routed = ApprovalAssignment::withoutGlobalScopes()->where('workflow', 'profile_changes')->pluck('subject_id');
        foreach (ProfileChangeRequest::withoutGlobalScopes()->where('status', 'pending')->whereNotIn('id', $routed)->get() as $request) {
            if ($employee = Employee::withoutGlobalScopes()->find($request->employee_id)) {
                app(ApprovalRouting::class)->assign('profile_changes', $request->id, $employee);
            }
        }
    }

    private function updateRoles(): void
    {
        foreach (DB::table('roles')->where('is_system', false)->get() as $role) {
            // A role this release adds, left by an earlier run: it gets its shipped settings, not those of an old role.
            if (in_array($role->slug, self::NEW_ROLES, true)) {
                $shipped = config('access.roles')[$role->slug];
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(Access::normalize($shipped['permissions'] ?? [])), 'scopes' => isset($shipped['scopes']) ? json_encode($shipped['scopes']) : null]);

                continue;
            }
            $keys = json_decode($role->permissions ?? '[]', true) ?: [];
            $has = fn (string $key) => in_array($key, $keys, true);
            $add = [];
            if ($has('employee_profiles.view')) {
                // A Line Manager does not need certificates, uploaded documents or signed contracts to lead a team.
                $add = ['field_access.contact', 'field_access.employment', 'field_access.emergency'];
                if ($role->slug !== 'line-manager') {
                    $add = [...$add, 'field_access.documents', 'field_access.signed_docs'];
                }
            }
            if ($has('leave_setup.update')) {
                $add = [...$add, 'field_access.medical', 'leave_setup.publish'];
            }
            if ($has('templates.create') || $has('templates.update')) {
                $add[] = 'templates.publish';
            }
            $update = [];
            if ($role->slug === 'admin') {
                $add = [...$add, 'approval_monitoring.view', 'approval_monitoring.reassign', 'approval_monitoring.override', 'balance_adjustments.approve', 'audit.export'];
                $keys = array_filter($keys, fn (string $key) => ! preg_match('/^(users|roles|approval_rules)\./', $key));
                if ($role->name === 'Admin' && ! DB::table('roles')->where('company_id', $role->company_id)->where('name', 'HR Administrator')->exists()) {
                    $update['name'] = 'HR Administrator';
                }
            }
            DB::table('roles')->where('id', $role->id)->update($update + ['permissions' => json_encode(array_values(array_unique([...$keys, ...$add])))]);
        }
        // A Super Admin holds every key.
        foreach (Role::withoutGlobalScopes()->where('is_system', true)->get() as $role) {
            $role->save();
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->get() as $role) {
            $keys = array_diff(json_decode($role->permissions ?? '[]', true) ?: [], self::ADDED);
            $update = [];
            if ($role->slug === 'admin') {
                $keys = [...array_diff($keys, ['balance_adjustments.approve', 'audit.export']), ...self::HANDED_OVER];
                $update = $role->name === 'HR Administrator' ? ['name' => 'Admin'] : [];
            }
            // The "branch" and "custom" reach do not exist before this migration: fall back to the narrowest one.
            $scopes = array_map(fn ($s) => in_array($s, ['branch', 'custom'], true) ? 'own' : $s, json_decode($role->scopes ?? 'null', true) ?? []);
            DB::table('roles')->where('id', $role->id)->update($update + ['permissions' => json_encode(array_values(array_unique($keys))), 'scopes' => $scopes ? json_encode($scopes) : null]);
        }
        // The new roles are kept (as custom roles) when somebody has them, and removed otherwise.
        foreach (DB::table('roles')->whereIn('slug', self::NEW_ROLES)->pluck('id') as $id) {
            if (! DB::table('users')->where('role_id', $id)->exists() && ! DB::table('user_roles')->where('role_id', $id)->exists()) {
                DB::table('roles')->where('id', $id)->delete();
            }
        }
        // A request with several steps goes back to the one approver it is waiting for.
        Schema::table('approval_assignments', function (Blueprint $table) {
            $table->dropColumn(['step', 'route', 'note', 'info_question', 'info_reply', 'info_asked_at']);
        });
        Schema::dropIfExists('approval_rule_versions');
        Schema::table('approval_rules', function (Blueprint $table) {
            $table->dropColumn(['steps', 'cases', 'required', 'skip_duplicate', 'draft', 'version']);
        });
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('custom_scope');
        });
    }
};
