<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use App\Support\ApprovalChain;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds the approver of a request from the requester's own record, not from a fixed person:
 * an employee asks, the system reads their Reporting Manager, and that manager receives it.
 *
 * Rules: nobody approves their own request; if the chosen type finds nobody the fallback type is used, then a Super Admin;
 * a delegate covers an absent approver; when the Reporting Manager changes, waiting requests follow the new manager
 * (unless the rule says otherwise); every assignment, reassignment and decision is written to the audit log.
 */
class ApprovalRouting
{
    public const DEFAULT_TYPE = 'hr_representative';

    public function rule(int $companyId, string $workflow): ApprovalRule
    {
        return ApprovalRule::withoutGlobalScopes()->where('company_id', $companyId)->where('workflow', $workflow)->first()
            ?? new ApprovalRule(['company_id' => $companyId, 'workflow' => $workflow, 'reassign_pending' => true,
                'approver_type' => config("approvals.workflows.$workflow.default_type", self::DEFAULT_TYPE),
                'fallback_type' => config("approvals.workflows.$workflow.default_fallback")]);
    }

    /** The permission that makes someone an HR approver of this workflow. */
    public static function hrKey(string $workflow): ?string
    {
        return config("approvals.workflows.$workflow.hr_key") ?? config("approvals.workflows.$workflow.keys.1");
    }

    /**
     * Who should decide for $employee. Returns [approver, pool, role_id, resolved_as, used_fallback] or null when nobody can.
     *
     * @return array{approver: ?User, pool: ?string, role_id: ?int, resolved_as: string, used_fallback: bool}|null
     */
    public function resolve(Employee $employee, string $workflow): ?array
    {
        $rule = $this->rule($employee->company_id, $workflow);
        // An HR admin's own profile is decided by a Super Admin only: HR does not approve HR.
        $requester = $employee->user_id ? User::find($employee->user_id) : null;
        $superKey = config("approvals.workflows.$workflow.super_admin_for");
        if (config("approvals.workflows.$workflow.super_admin_only")
            || ($workflow === 'profile_changes' && ProfileChangeRequest::needsSuperAdmin($requester))
            || ($superKey && $requester && ! $requester->isSuperAdmin() && $requester->hasPermission($superKey))) {
            $super = User::superAdmins($employee->company_id)->first(fn (User $u) => $this->eligible($u, $employee));

            return $super ? ['approver' => $super, 'pool' => null, 'role_id' => null, 'resolved_as' => 'super_admin', 'used_fallback' => false] : null;
        }
        $found = $this->byType($rule->approver_type, $employee, $workflow, $rule->approver_employee_id, $rule->approver_role_id);
        $type = $rule->approver_type;
        $fellBack = false;
        if (! $found && $rule->fallback_type) {
            $found = $this->byType($rule->fallback_type, $employee, $workflow, $rule->fallback_employee_id, $rule->fallback_role_id);
            $type = $rule->fallback_type;
            $fellBack = (bool) $found;
        }
        if (! $found) {
            $super = User::superAdmins($employee->company_id)->first(fn (User $u) => $this->eligible($u, $employee));
            if (! $super) {
                return null;
            }
            $found = ['approver' => $super, 'pool' => null, 'role_id' => null];
            $type = 'super_admin';
            $fellBack = true;
        }

        return $found + ['resolved_as' => $type, 'used_fallback' => $fellBack];
    }

    /** @return array{approver: ?User, pool: ?string, role_id: ?int}|null */
    private function byType(string $type, Employee $employee, string $workflow, ?int $employeeId, ?int $roleId): ?array
    {
        $person = fn (?int $id) => ($u = $this->userOf($id)) && $this->eligible($u, $employee) ? ['approver' => $u, 'pool' => null, 'role_id' => null] : null;

        switch ($type) {
            case 'reporting_manager':
                return $person($employee->reporting_manager_id);
            case 'second_level_manager':
                $manager = $employee->reporting_manager_id ? Employee::withoutGlobalScopes()->find($employee->reporting_manager_id) : null;

                return $person($manager?->reporting_manager_id);
            case 'department_head':
                $dept = $employee->department_id ? $employee->department()->withoutGlobalScopes()->first() : null;

                return $person($dept?->head_id);
            case 'specific_employee':
                return $person($employeeId);
            case 'system_role':
                $has = $roleId && $this->roleHolders($roleId, $employee->company_id)->contains(fn (User $u) => $this->eligible($u, $employee));

                return $has ? ['approver' => null, 'pool' => 'role', 'role_id' => $roleId] : null;
            case 'hr_representative':
                $key = self::hrKey($workflow);
                $has = $key && User::withPermission($key, $employee->company_id)->contains(fn (User $u) => $this->eligible($u, $employee));

                return $has ? ['approver' => null, 'pool' => 'hr', 'role_id' => null] : null;
        }

        return null;
    }

    private function userOf(?int $employeeId): ?User
    {
        $userId = $employeeId ? Employee::withoutGlobalScopes()->whereKey($employeeId)->value('user_id') : null;

        return $userId ? User::find($userId) : null;
    }

    /** Active, and never the requester. */
    private function eligible(User $user, Employee $employee): bool
    {
        return $user->is_active && $user->id !== $employee->user_id;
    }

    /** @return Collection<int, User> */
    private function roleHolders(int $roleId, int $companyId): Collection
    {
        return User::where('company_id', $companyId)->where('is_active', true)->get()
            ->filter(fn (User $u) => $u->role_id === $roleId || collect($u->accessGrants())->contains(fn ($g) => $g['role']->id === $roleId))->values();
    }

    /** Route a new request. Replaces any waiting assignment for the same request. */
    public function assign(string $workflow, int $subjectId, Employee $employee): ?ApprovalAssignment
    {
        $route = $this->resolve($employee, $workflow);
        ApprovalAssignment::withoutGlobalScopes()->where('workflow', $workflow)->where('subject_id', $subjectId)->where('status', 'pending')->delete();
        if (! $route) {
            $this->log($employee->company_id, 'Approval could not be routed', $workflow, $employee, ['reason' => 'no eligible approver, fallback or Super Admin']);

            return null;
        }
        $assignment = ApprovalAssignment::withoutGlobalScopes()->create([
            'company_id' => $employee->company_id, 'workflow' => $workflow, 'subject_id' => $subjectId, 'employee_id' => $employee->id,
            'approver_id' => $route['approver']?->id, 'pool' => $route['pool'], 'role_id' => $route['role_id'],
            'resolved_as' => $route['resolved_as'], 'used_fallback' => $route['used_fallback'],
        ]);
        $this->log($employee->company_id, 'Approval assigned', $workflow, $employee, ['approver' => $this->label($assignment), 'type' => $this->typeLabel($assignment->resolved_as)]
            + ($assignment->used_fallback ? ['fallback used' => 'yes'] : []));
        // A pool of HR approvers is told by the module itself (it already notifies its reviewers).
        if ($assignment->pool !== 'hr' || $workflow !== 'profile_changes') {
            $this->notifyAll($this->deciders($assignment), 'Approval waiting: '.config("approvals.workflows.$workflow.label"),
                $employee->display_name.' sent a request for your decision.', url('/approvals'), $assignment->id);
        }

        return $assignment;
    }

    /** The Reporting Manager changed: send the employee's waiting requests to whoever the rule now finds. */
    public function reassignPending(Employee $employee, string $because = 'reporting manager changed'): int
    {
        $moved = 0;
        $waiting = ApprovalAssignment::withoutGlobalScopes()->where('employee_id', $employee->id)->where('status', 'pending')->get();
        foreach ($waiting as $assignment) {
            if (! $this->rule($employee->company_id, $assignment->workflow)->reassign_pending) {
                continue;
            }
            $route = $this->resolve($employee, $assignment->workflow);
            if (! $route || ($route['approver']?->id === $assignment->approver_id && $route['pool'] === $assignment->pool && $route['role_id'] === $assignment->role_id)) {
                continue;
            }
            $before = $this->label($assignment);
            $history = [...($assignment->history ?? []), ['from' => $before, 'at' => now()->toDateTimeString(), 'by' => auth()->user()?->name ?? 'System']];
            $assignment->update(['approver_id' => $route['approver']?->id, 'pool' => $route['pool'], 'role_id' => $route['role_id'],
                'resolved_as' => $route['resolved_as'], 'used_fallback' => $route['used_fallback'], 'history' => $history]);
            $this->log($employee->company_id, 'Approval reassigned', $assignment->workflow, $employee, ['from' => $before, 'to' => $this->label($assignment), 'because' => $because]);
            $this->notifyAll($this->deciders($assignment), 'Approval reassigned to you',
                $employee->display_name.'\'s waiting request now comes to you.', url('/approvals'), $assignment->id);
            $moved++;
        }

        return $moved;
    }

    /** People who may decide this assignment right now (the approver or pool, plus anyone covering for the approver). @return Collection<int, User> */
    public function deciders(ApprovalAssignment $a): Collection
    {
        $employee = Employee::withoutGlobalScopes()->find($a->employee_id);
        $people = match (true) {
            $a->approver_id !== null => User::whereKey($a->approver_id)->get(),
            $a->pool === 'role' => $this->roleHolders((int) $a->role_id, $a->company_id),
            // HR approvers whose data scope reaches this employee.
            $a->pool === 'hr' => User::firstLine(User::withPermission(self::hrKey($a->workflow), $a->company_id)
                ->filter(fn (User $u) => ! $employee || Access::reaches($u, $employee, $a->workflow))),
            default => collect(),
        };
        $covering = $people->flatMap(fn (User $u) => ApprovalChain::cover($u, $a->workflow)->pluck('delegate'))->filter();

        return $people->merge($covering)->unique('id')->filter(fn (User $u) => $u->is_active && $u->id !== $employee?->user_id)->values();
    }

    /** May this user decide this assignment? Waiting, assigned to them (or to someone they cover) and never their own request. */
    public function canDecide(User $user, ApprovalAssignment $a): bool
    {
        if ($a->status !== 'pending' || $user->company_id !== $a->company_id) {
            return false;
        }
        $employee = Employee::withoutGlobalScopes()->find($a->employee_id);
        if ($employee?->user_id === $user->id) {
            return false;
        }

        return match (true) {
            $a->approver_id !== null => $a->approver_id === $user->id || ApprovalChain::cover(User::findOrFail($a->approver_id), $a->workflow)->contains('delegate_id', $user->id),
            default => $this->deciders($a)->contains('id', $user->id),
        };
    }

    /** Waiting items this user is the approver for. @return Collection<int, ApprovalAssignment> */
    public function waitingFor(User $user): Collection
    {
        return ApprovalAssignment::withoutGlobalScopes()->with('employee')->where('company_id', $user->company_id)->where('status', 'pending')
            ->oldest()->get()->filter(fn (ApprovalAssignment $a) => $this->canDecide($user, $a))->values();
    }

    /** The request was decided: close its assignment and log who, noting when a delegate decided. */
    public function settle(string $workflow, int $subjectId, string $outcome, ?User $by): void
    {
        $a = ApprovalAssignment::withoutGlobalScopes()->where('workflow', $workflow)->where('subject_id', $subjectId)->where('status', 'pending')->first();
        if (! $a) {
            return;
        }
        $employee = Employee::withoutGlobalScopes()->find($a->employee_id);
        $a->update(['status' => $outcome, 'decided_by' => $by?->id, 'decided_at' => now()]);
        $note = [];
        if ($by && $a->approver_id && $by->id !== $a->approver_id) {
            $note['decided as'] = 'cover for '.User::find($a->approver_id)?->name;
        }
        $this->log($a->company_id, 'Approval '.$outcome, $workflow, $employee, ['by' => $by?->name ?? 'System'] + $note);
    }

    public function label(ApprovalAssignment $a): string
    {
        return match (true) {
            $a->approver_id !== null => User::find($a->approver_id)?->name ?? 'Unknown',
            $a->pool === 'role' => 'Anyone with the '.(Role::withoutGlobalScopes()->find($a->role_id)?->name ?? 'selected').' role',
            default => 'HR approvers',
        };
    }

    public function typeLabel(string $type): string
    {
        return config('approvals.approver_types')[$type] ?? ($type === 'super_admin' ? 'Super Admin (fallback)' : $type);
    }

    private function notifyAll(Collection $users, string $title, string $body, string $url, int $assignmentId): void
    {
        foreach ($users as $user) {
            DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'type' => 'approval-assigned', 'notifiable_type' => User::class, 'notifiable_id' => $user->id,
                'data' => ['title' => $title, 'body' => $body, 'action_url' => $url, 'subject_type' => 'approval', 'subject_id' => $assignmentId]]);
        }
    }

    private function log(int $companyId, string $event, string $workflow, ?Employee $employee, array $changes): void
    {
        $label = config("approvals.workflows.$workflow.label", $workflow).' – '.($employee ? $employee->employee_code.' '.$employee->display_name : '');
        if (auth()->check() && auth()->user()->company_id === $companyId) {
            AuditLog::record($event, 'Approval', $label, $changes);

            return;
        }
        AuditLog::create(['company_id' => $companyId, 'actor_name' => 'System', 'event' => $event, 'record_type' => 'Approval', 'record_label' => $label, 'changes' => $changes]);
    }
}
