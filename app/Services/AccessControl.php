<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Position;
use App\Models\Role;
use App\Models\RoleVersion;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Leave\Notify;
use App\Support\Access;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Who holds which role, who can sign in, and what a role allows. Only the Super Administrator changes these; a change
 * applies at once and is kept in the history. Nobody is given the Super Administrator role here.
 */
class AccessControl
{
    /**
     * Every role of a person, the one in effect or planned. "main" is the role kept on the login itself.
     *
     * @return Collection<int, object{id: string, role: Role, scope: ?string, custom: array, starts_on: ?Carbon, ends_on: ?Carbon}>
     */
    public function rolesOf(User $user): Collection
    {
        $main = $user->role ? [(object) ['id' => 'main', 'role' => $user->role, 'scope' => null, 'custom' => [], 'starts_on' => null, 'ends_on' => null]] : [];

        return collect($main)->concat(UserRole::withoutGlobalScopes()->with('role')->where('user_id', $user->id)->where('status', 'active')->where('kind', '!=', 'main')
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))->orderBy('id')->get()
            ->map(fn (UserRole $a) => (object) ['id' => (string) $a->id, 'role' => $a->role, 'scope' => $a->scope === 'all' ? null : $a->scope, 'custom' => $a->scope_custom ?? [], 'starts_on' => $a->starts_on, 'ends_on' => $a->ends_on]));
    }

    /** @param  array<string, array<int, mixed>>  $custom  chosen departments, offices or employees of a picked scope */
    public function assign(User $target, Role $role, ?string $endsOn, ?string $scope, array $custom, User $by): void
    {
        $this->guard($by, $target);
        $refusal = match (true) {
            $role->is_system => 'The '.$role->name.' role is managed by the system and cannot be assigned.',
            ! $role->is_active => $role->name.' is inactive. Activate the role first.',
            $target->isSuperAdmin() => $target->name.' already has full access.',
            $this->rolesOf($target)->contains(fn ($r) => $r->role->id === $role->id) => $target->name.' already has '.$role->name.'. Remove it first to change its expiry or scope.',
            default => null,
        };
        if ($refusal) {
            throw ValidationException::withMessages(['roleId' => $refusal]);
        }
        DB::transaction(function () use ($target, $role, $endsOn, $scope, $custom, $by) {
            if (! $target->role_id && ! $endsOn && ! $scope) {
                $target->forceFill(['role_id' => $role->id])->save();
            } else {
                UserRole::create(['company_id' => $target->company_id, 'user_id' => $target->id, 'role_id' => $role->id, 'kind' => $endsOn ? 'temporary' : 'permanent', 'status' => 'active',
                    'starts_on' => today(), 'ends_on' => $endsOn, 'scope' => $scope, 'scope_custom' => $custom ?: null, 'reason' => 'Assigned in Employee Access', 'requested_by' => $by->id, 'decided_by' => $by->id, 'decided_at' => now()]);
            }
            AuditLog::record('Role assigned', 'User', $target->email, array_filter(['role' => $role->name, 'expires' => $endsOn ? Carbon::parse($endsOn)->format('d M Y') : null, 'limited to' => $scope ? config('access.scopes')[$scope] : null]));
            Notify::user($target->id, $role->name.' assigned', 'You have the '.$role->name.' role'.($endsOn ? ' until '.Carbon::parse($endsOn)->format('d M Y') : '').'.', route('dashboard'));
            $this->afterChange($target);
        });
    }

    /** $id: "main" or the id of the assignment. */
    public function remove(User $target, string $id, User $by): void
    {
        $this->guard($by, $target);
        $held = $this->rolesOf($target)->firstWhere('id', $id);
        abort_unless($held && ! $held->role->is_system, 404);
        DB::transaction(function () use ($target, $held, $by) {
            if ($held->id === 'main') {
                // The next lasting role without a limit takes its place on the login.
                $next = $this->rolesOf($target)->first(fn ($r) => $r->id !== 'main' && ! $r->ends_on && ! $r->scope);
                $target->forceFill(['role_id' => $next?->role->id])->save();
                if ($next) {
                    UserRole::whereKey($next->id)->update(['kind' => 'main', 'status' => 'applied']);
                    User::$accessVersion++;
                }
            } else {
                UserRole::findOrFail($held->id)->update(['status' => 'revoked', 'decided_by' => $by->id, 'decided_at' => now(), 'ends_on' => today()]);
            }
            AuditLog::record('Role removed', 'User', $target->email, ['role' => $held->role->name]);
            Notify::user($target->id, $held->role->name.' removed', 'You no longer have the '.$held->role->name.' role.', route('dashboard'));
            $this->afterChange($target);
        });
    }

    public function setLogin(User $target, bool $active, User $by): void
    {
        $this->guard($by, $target);
        $employee = Employee::withoutGlobalScopes()->where('user_id', $target->id)->first();
        if ($active && ($employee?->archived_at || $employee?->status === 'terminated')) {
            throw ValidationException::withMessages(['process' => $employee->archived_at ? 'This employee is archived. Restore them in the employee directory first.' : 'This employee was terminated. Use Rejoin in Employee lifecycle first.']);
        }
        DB::transaction(function () use ($target, $active) {
            $target->forceFill(['is_active' => $active] + ($active ? [] : ['remember_token' => Str::random(60)]))->save();
            if (! $active) {
                DB::table('sessions')->where('user_id', $target->id)->delete();
            }
            AuditLog::record($active ? 'Login activated' : 'Login suspended', 'User', $target->email);
            $this->afterChange($target);
        });
    }

    private function guard(User $by, User $target): void
    {
        abort_unless($by->isSuperAdmin() && $by->company_id === $target->company_id, 403);
        abort_if($target->id === $by->id || $target->isSuperAdmin(), 403, 'The Super Administrator login is protected by the system.');
    }

    /** Requests this person can no longer decide go to whoever the workflow finds now. */
    private function afterChange(User $target): void
    {
        $target->forgetAccess();
        ApprovalAssignment::withoutGlobalScopes()->with('employee')->where('approver_id', $target->id)->where('status', 'pending')->get()
            ->pluck('employee')->filter()->unique('id')->each(fn (Employee $e) => app(ApprovalRouting::class)->reassignPending($e, 'access changed'));
    }

    /**
     * Create or change a role. Every save is a new version.
     *
     * @param  array{name: string, description: ?string, is_active: bool, grants: array, fields: array}  $data
     */
    public function saveRole(?Role $role, array $data, User $by, ?Role $copiedFrom = null): Role
    {
        abort_unless($by->isSuperAdmin(), 403);
        abort_if($role?->is_system, 403, 'The Super Administrator role cannot be changed.');
        $data['grants'] = array_intersect_key($data['grants'], Access::catalog());
        ksort($data['grants']);

        return DB::transaction(function () use ($role, $data, $by, $copiedFrom) {
            if ($role) {
                $before = $this->snapshot($role);
                if (! RoleVersion::where('role_id', $role->id)->exists()) {
                    RoleVersion::create(['company_id' => $role->company_id, 'role_id' => $role->id, 'version' => $role->version, 'definition' => $before]);
                }
                $role->update($data + ['version' => $role->version + 1]);
            } else {
                $before = null;
                $role = Role::create($data + ['company_id' => $by->company_id, 'version' => 1, 'parent_id' => $copiedFrom?->id]);
            }
            $after = $this->snapshot($role);
            RoleVersion::create(['company_id' => $role->company_id, 'role_id' => $role->id, 'version' => $role->version, 'definition' => $after, 'created_by' => $by->id]);
            AuditLog::record($before ? 'Role updated' : 'Role created', 'Role', $role->name, ['version' => $role->version] + ($before ? $this->difference($before, $after) : ['permissions' => count($after['grants'])]));
            if ($before) {
                app(ApprovalRouting::class)->reassignPending(because: 'a role changed', companyId: $role->company_id);
            }

            return $role;
        });
    }

    /** @return array{name: string, description: ?string, is_active: bool, grants: array, fields: array} */
    public function snapshot(Role $role): array
    {
        return ['name' => $role->name, 'description' => $role->description, 'is_active' => $role->is_active] + $role->configuration();
    }

    /** What two versions differ in, in words. @return array<string, mixed> */
    public function difference(array $before, array $after): array
    {
        $label = fn (string $key) => Access::catalog()[$key]['label'].' · '.Access::catalog()[$key]['action'];
        $known = fn (array $grants) => array_intersect_key($grants, Access::catalog());
        [$old, $new] = [$known($before['grants']), $known($after['grants'])];
        $scoped = array_filter(array_keys(array_intersect_key($new, $old)), fn ($k) => $new[$k]['scope'] !== $old[$k]['scope'] || ($new[$k]['custom'] ?? []) != ($old[$k]['custom'] ?? []));
        $fields = array_filter(array_keys(config('access.fields')), fn ($f) => ($before['fields'][$f] ?? null) != ($after['fields'][$f] ?? null));

        return array_filter([
            'name' => $before['name'] !== $after['name'] ? ['from' => $before['name'], 'to' => $after['name']] : null,
            'status' => $before['is_active'] !== $after['is_active'] ? ($after['is_active'] ? 'Active' : 'Inactive') : null,
            'description' => $before['description'] !== $after['description'] ? 'changed' : null,
            'added' => array_map($label, array_keys(array_diff_key($new, $old))),
            'removed' => array_map($label, array_keys(array_diff_key($old, $new))),
            'scope changed' => array_values(array_map(fn ($k) => $label($k).': '.config('access.scopes')[$new[$k]['scope']], $scoped)),
            'information access changed' => array_values(array_map(fn ($f) => config("access.fields.$f.label"), $fields)),
        ]);
    }

    /**
     * Department transfer, promotion, manager change, termination or rejoin. A date in the future plans the change;
     * the daily "access:sweep" command carries it out on that day. Requests already sent keep their approvers.
     *
     * @param  array{department_id?: ?int, position_id?: ?int, manager_id?: ?int, office_city?: ?string}  $to
     */
    public function lifecycle(Employee $employee, string $type, array $to, string $date, string $reason, User $by): EmployeeAssignment
    {
        abort_unless($by->isSuperAdmin() && $by->company_id === $employee->company_id, 403);
        abort_if($employee->user_id === $by->id || $employee->user?->isSuperAdmin(), 403, 'The Super Administrator is protected by the system.');
        $this->ensurePossible($employee, $type, $to);

        return DB::transaction(function () use ($employee, $type, $to, $date, $reason, $by) {
            $change = EmployeeAssignment::create(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'action_type' => $type, 'effective_date' => $date, 'remarks' => $reason, 'created_by' => $by->id,
                'department_id' => $to['department_id'] ?? null, 'position_id' => $to['position_id'] ?? null, 'manager_id' => $to['manager_id'] ?? null, 'office_city' => $to['office_city'] ?? null, 'status' => 'scheduled']);
            if ($change->effective_date->isFuture()) {
                AuditLog::record(EmployeeAssignment::LIFECYCLE[$type].' scheduled', 'Employee', $employee->employee_code.' '.$employee->display_name, ['effective' => $change->effective_date->format('d M Y'), 'reason' => $reason]);
            } else {
                $this->carryOut($change);
            }

            return $change;
        });
    }

    private function ensurePossible(Employee $employee, string $type, array $to): void
    {
        $problem = match (true) {
            $type === 'rejoin' && $employee->status !== 'terminated' => ['lifecycleType' => 'Only a terminated employee can rejoin.'],
            $type !== 'rejoin' && $employee->status === 'terminated' => ['lifecycleType' => 'This employee was terminated. Use Rejoin first.'],
            $type === 'manager' && ($to['manager_id'] ?? null) && ($to['manager_id'] === $employee->id || in_array($to['manager_id'], Access::reportIds($employee), true)) => ['managerId' => 'This would create a reporting loop. Choose someone who does not report to this employee.'],
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages($problem);
        }
    }

    private function carryOut(EmployeeAssignment $change): void
    {
        $employee = Employee::withoutGlobalScopes()->with('department', 'position', 'manager', 'user')->findOrFail($change->employee_id);
        $this->ensurePossible($employee, $change->action_type, ['manager_id' => $change->manager_id]);
        $say = fn (Employee $e) => ['department' => $e->department?->name, 'office' => $e->office_city, 'position' => $e->position?->name, 'manager' => $e->manager?->display_name, 'employment' => ucfirst(str_replace('_', '-', $e->status))];
        $before = $say($employee);
        $position = $change->position_id ? Position::withoutGlobalScopes()->find($change->position_id) : null;
        $employee->update(match ($change->action_type) {
            'transfer' => ['department_id' => $change->department_id, 'office_city' => $change->office_city ?: $employee->office_city] + ($position ? ['position_id' => $position->id] : []),
            'promotion' => ['position_id' => $change->position_id] + ($position?->grade_id ? ['grade_id' => $position->grade_id] : []),
            'manager' => ['reporting_manager_id' => $change->manager_id, 'reporting_effective_date' => $change->effective_date],
            'termination' => ['status' => 'terminated'],
            'rejoin' => ['status' => 'active'],
        });
        if ($employee->user && in_array($change->action_type, ['termination', 'rejoin'], true)) {
            $user = $employee->user;
            // Somebody who comes back starts without roles, and without a login until it is activated.
            if ($change->action_type === 'rejoin') {
                UserRole::withoutGlobalScopes()->where('user_id', $user->id)->where('status', 'active')->update(['status' => 'revoked', 'decided_at' => now(), 'decision_note' => 'Rejoined']);
                User::$accessVersion++;
            }
            $user->forceFill(['is_active' => false, 'remember_token' => Str::random(60)] + ($change->action_type === 'rejoin' ? ['role_id' => null] : []))->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->afterChange($user);
        }
        $after = $say($employee->fresh(['department', 'position', 'manager']));
        $changed = array_keys(array_diff_assoc($after, $before));
        $change->update(['status' => 'applied', 'before' => array_intersect_key($before, array_flip($changed)), 'after' => array_intersect_key($after, array_flip($changed))]);
        AuditLog::create(['company_id' => $employee->company_id, 'actor_id' => $change->created_by, 'actor_name' => $change->author?->name ?? 'System', 'event' => EmployeeAssignment::LIFECYCLE[$change->action_type], 'record_type' => 'Employee',
            'record_label' => $employee->employee_code.' '.$employee->display_name, 'changes' => collect($changed)->mapWithKeys(fn ($k) => [$k => ['from' => $before[$k], 'to' => $after[$k]]])->all() + ['reason' => $change->remarks]]);
    }

    /** Departments and positions a transfer may lead to belong together. */
    public function positionFits(?int $positionId, int $departmentId): bool
    {
        return ! $positionId || Position::whereKey($positionId)->value('department_id') === Department::whereKey($departmentId)->value('id');
    }

    /**
     * Daily: carry out planned changes, end expired roles and warn 7 days and 1 day before.
     *
     * @return array{0: int, 1: int, 2: int} [roles ended, warnings sent, changes carried out]
     */
    public function sweep(?Carbon $today = null): array
    {
        $today ??= today();
        [$ended, $warned, $applied] = [0, 0, 0];
        foreach (EmployeeAssignment::withoutGlobalScopes()->where('status', 'scheduled')->whereDate('effective_date', '<=', $today)->orderBy('effective_date')->get() as $change) {
            try {
                DB::transaction(fn () => $this->carryOut($change));
                $applied++;
            } catch (ValidationException $e) {
                $change->update(['status' => 'failed', 'remarks' => $change->remarks.' — not applied: '.collect($e->errors())->flatten()->first()]);
            }
        }
        foreach (UserRole::withoutGlobalScopes()->with(['role', 'user'])->where('status', 'active')->whereNotNull('ends_on')->get() as $a) {
            $people = array_unique(array_filter([$a->user_id, $a->requested_by]));
            if ($a->ends_on->lt($today)) {
                $a->forceFill(['status' => 'expired'])->save();
                AuditLog::create(['company_id' => $a->company_id, 'actor_name' => 'System', 'event' => 'Role expired', 'record_type' => 'User', 'record_label' => $a->user?->email, 'changes' => ['role' => $a->role->name]]);
                foreach ($people as $id) {
                    Notify::user($id, $a->role->name.' has ended', 'The '.$a->role->name.' role of '.$a->user?->name.' ended on '.$a->ends_on->format('d M Y').'.', route('dashboard'));
                }
                $this->afterChange($a->user);
                $ended++;

                continue;
            }
            $days = (int) $today->diffInDays($a->ends_on, false);
            $column = match (true) {
                $days <= 1 && ! $a->warned_day_at => 'warned_day_at',
                $days <= 7 && $days > 1 && ! $a->warned_week_at => 'warned_week_at',
                default => null,
            };
            if ($column) {
                foreach ($people as $id) {
                    Notify::user($id, $a->role->name.' ends '.($days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : 'in '.$days.' days')), 'The '.$a->role->name.' role of '.$a->user?->name.' ends on '.$a->ends_on->format('d M Y').'.', route('dashboard'));
                }
                $a->forceFill([$column => now()])->save();
                $warned++;
            }
        }

        return [$ended, $warned, $applied];
    }

    public function lastSuperAdmin(User $user): bool
    {
        return User::superAdmins($user->company_id)->where('id', '!=', $user->id)->isEmpty();
    }
}
