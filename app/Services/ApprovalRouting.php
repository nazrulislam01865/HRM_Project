<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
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
 * (unless the rule says otherwise); a workflow can have several steps, and the request is decided at the last one,
 * or at any step that rejects it; every assignment, reassignment and decision is written to the audit log.
 */
class ApprovalRouting
{
    public const DEFAULT_TYPE = 'hr_representative';

    /** The saved workflow, or the shipped one (config/approvals.php) until it is saved. */
    public function rule(int $companyId, string $workflow): ApprovalRule
    {
        return ApprovalRule::withoutGlobalScopes()->where('company_id', $companyId)->where('workflow', $workflow)->first()
            ?? new ApprovalRule(['company_id' => $companyId, 'workflow' => $workflow, 'approver_type' => self::DEFAULT_TYPE,
                'steps' => config("approvals.workflows.$workflow.default_steps"), 'cases' => config("approvals.workflows.$workflow.default_cases")]);
    }

    /**
     * The HR approvers of a workflow: everyone who may approve it and, where the workflow names one, holds its HR
     * permission too (so a Line Manager, or someone who only prepares HR data, is not one of them).
     *
     * @return Collection<int, User>
     */
    public static function hrApprovers(string $workflow, int $companyId): Collection
    {
        $approve = config("approvals.workflows.$workflow.keys.1");
        $also = config("approvals.workflows.$workflow.hr_key");

        return $approve ? User::withPermission($approve, $companyId)->filter(fn (User $u) => $u->is_active && (! $also || $u->hasPermission($also)))->values() : collect();
    }

    /** HR does not approve HR, and a Department Head answers to the Super Admin: their own requests skip the normal steps. */
    public function goesToSuperAdmin(Employee $employee, string $workflow): bool
    {
        $def = config("approvals.workflows.$workflow");
        if ($def['super_admin_only'] ?? false) {
            return true;
        }
        $user = $employee->user_id ? User::find($employee->user_id) : null;
        if ($user?->isSuperAdmin()) {
            return false;
        }

        return ($user && self::hrApprovers($workflow, $employee->company_id)->contains('id', $user->id))
            || (($def['super_admin_for_heads'] ?? false) && Department::withoutGlobalScopes()->where('head_id', $employee->id)->exists());
    }

    /**
     * What special cases can look at.
     *
     * @return array<string, mixed>
     */
    public function facts(string $workflow, int $subjectId, Employee $employee): array
    {
        $model = config("approvals.workflows.$workflow.model");
        $subject = $model ? $model::withoutGlobalScopes()->find($subjectId) : null;

        return ['days' => abs((float) $subject?->getAttribute('days')), 'leave_type' => $subject?->getAttribute('leave_type_id'),
            'cancellation' => $subject?->getAttribute('status') === 'cancel_pending' ? 'yes' : 'no',
            'department' => $employee->department_id, 'employment_type' => $employee->employment_type];
    }

    /**
     * The steps a request takes: the Super Admin alone, those of the first special case that fits, or the normal ones.
     *
     * @param  array<string, mixed>  $facts
     * @return array<int, array>
     */
    public function steps(Employee $employee, string $workflow, array $facts = [], ?array $definition = null): array
    {
        if ($this->goesToSuperAdmin($employee, $workflow)) {
            return [ApprovalRule::step(['type' => 'super_admin'])];
        }
        $definition ??= $this->rule($employee->company_id, $workflow)->definition();
        $facts += ['department' => $employee->department_id, 'employment_type' => $employee->employment_type];
        foreach ($definition['cases'] as $case) {
            $fact = $facts[$case['field']] ?? null;
            if ($fact !== null && ($case['field'] === 'days' ? (float) $fact > (float) $case['value'] : (string) $fact === (string) $case['value'])) {
                return $case['steps'];
            }
        }

        return $definition['steps'];
    }

    /**
     * Who should decide for $employee at a step (the first one when none is given). Null when nobody can.
     *
     * @param  array<int, int>  $exclude  users who may not decide it, besides the employee
     * @return array{approver: ?User, pool: ?string, role_id: ?int, resolved_as: string, used_fallback: bool}|null
     */
    public function resolve(Employee $employee, string $workflow, ?array $step = null, array $exclude = []): ?array
    {
        $step ??= $this->steps($employee, $workflow)[0];
        $found = $this->byType($step['type'], $employee, $workflow, $step['employee_id'], $step['role_id'], $exclude);
        if ($found) {
            return $found + ['resolved_as' => $step['type'], 'used_fallback' => false];
        }
        foreach (array_filter([$step['fallback_type'], 'super_admin']) as $type) {
            if ($found = $this->byType($type, $employee, $workflow, $step['fallback_employee_id'], $step['fallback_role_id'], $exclude)) {
                return $found + ['resolved_as' => $type, 'used_fallback' => true];
            }
        }

        return null;
    }

    /** @return array{approver: ?User, pool: ?string, role_id: ?int}|null */
    private function byType(string $type, Employee $employee, string $workflow, ?int $employeeId, ?int $roleId, array $exclude): ?array
    {
        $ok = fn (?User $u) => $u && $this->eligible($u, $employee) && ! in_array($u->id, $exclude, true);
        $person = fn (?User $u) => $ok($u) ? ['approver' => $u, 'pool' => null, 'role_id' => null] : null;

        switch ($type) {
            case 'reporting_manager':
                return $person($this->userOf($employee->reporting_manager_id));
            case 'second_level_manager':
                $manager = $employee->reporting_manager_id ? Employee::withoutGlobalScopes()->find($employee->reporting_manager_id) : null;

                return $person($this->userOf($manager?->reporting_manager_id));
            case 'department_head':
                $dept = $employee->department_id ? $employee->department()->withoutGlobalScopes()->first() : null;

                return $person($this->userOf($dept?->head_id));
            case 'specific_employee':
                return $person($this->userOf($employeeId));
            case 'super_admin':
                return $person(User::superAdmins($employee->company_id)->first($ok));
            case 'system_role':
                return $roleId && $this->roleHolders($roleId, $employee->company_id)->contains($ok) ? ['approver' => null, 'pool' => 'role', 'role_id' => $roleId] : null;
            case 'hr_representative':
                return $this->hrPool($employee, $workflow, $exclude)->isNotEmpty() ? ['approver' => null, 'pool' => 'hr', 'role_id' => null] : null;
        }

        return null;
    }

    /** HR approvers whose data scope reaches this employee; a Super Admin only when there is nobody else. @return Collection<int, User> */
    private function hrPool(Employee $employee, string $workflow, array $exclude = []): Collection
    {
        return User::firstLine(self::hrApprovers($workflow, $employee->company_id)
            ->filter(fn (User $u) => $this->eligible($u, $employee) && ! in_array($u->id, $exclude, true) && Access::reaches($u, $employee, $workflow)));
    }

    /** Whoever made the request on the employee's behalf never decides it. @return array<int, int> */
    private function makers(string $workflow, int $subjectId): array
    {
        $column = config("approvals.workflows.$workflow.maker");

        return $column ? array_filter([(int) config("approvals.workflows.$workflow.model")::withoutGlobalScopes()->whereKey($subjectId)->value($column)]) : [];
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

    /**
     * Route a new request to its first step. Replaces any waiting assignment for the same request. When nobody can decide,
     * the employee is told straight away (null), except for profile changes, which are kept and shown as blocked.
     * An assignment that comes back "approved" means the workflow needs no approval: the caller applies the request.
     */
    public function assign(string $workflow, int $subjectId, Employee $employee): ?ApprovalAssignment
    {
        ApprovalAssignment::withoutGlobalScopes()->where('workflow', $workflow)->where('subject_id', $subjectId)->where('status', 'pending')->delete();
        $steps = $this->steps($employee, $workflow, $this->facts($workflow, $subjectId, $employee));
        if (! $this->rule($employee->company_id, $workflow)->required && ! config("approvals.workflows.$workflow.always")) {
            $this->log($employee->company_id, 'Approved automatically', $workflow, $employee, ['reason' => 'this workflow needs no approval']);

            return ApprovalAssignment::withoutGlobalScopes()->create(['company_id' => $employee->company_id, 'workflow' => $workflow, 'subject_id' => $subjectId,
                'employee_id' => $employee->id, 'resolved_as' => 'automatic', 'status' => 'approved', 'decided_at' => now(), 'route' => []]);
        }
        $route = $this->resolve($employee, $workflow, $steps[0], $this->makers($workflow, $subjectId));
        if (! $route) {
            $this->log($employee->company_id, 'Approval could not be routed', $workflow, $employee, ['reason' => 'no eligible approver, fallback or Super Admin']);

            return $workflow === 'profile_changes' ? $this->place($workflow, $subjectId, $employee, $steps, 1, null) : null;
        }

        return $this->place($workflow, $subjectId, $employee, $steps, 1, $route);
    }

    /** Put a request in front of the people of one step and tell them. Without a route it is blocked until someone reassigns it. */
    private function place(string $workflow, int $subjectId, Employee $employee, array $steps, int $number, ?array $route): ApprovalAssignment
    {
        $assignment = ApprovalAssignment::withoutGlobalScopes()->create([
            'company_id' => $employee->company_id, 'workflow' => $workflow, 'subject_id' => $subjectId, 'employee_id' => $employee->id,
            'approver_id' => ($route['approver'] ?? null)?->id, 'pool' => $route['pool'] ?? null, 'role_id' => $route['role_id'] ?? null,
            'resolved_as' => $route['resolved_as'] ?? 'nobody', 'used_fallback' => $route['used_fallback'] ?? false, 'step' => $number, 'route' => $steps,
        ]);
        if (! $route) {
            return $assignment;
        }
        $this->log($employee->company_id, 'Approval assigned', $workflow, $employee, ['approver' => $this->label($assignment), 'type' => $this->typeLabel($assignment->resolved_as)]
            + (count($steps) > 1 ? ['step' => $number.' of '.count($steps)] : [])
            + ($assignment->used_fallback ? ['fallback used' => 'yes'] : []));
        // A pool of HR approvers is told by the module itself (it already notifies its reviewers), but only about the first step.
        if ($assignment->pool !== 'hr' || $workflow !== 'profile_changes' || $number > 1) {
            $this->notifyAll($this->deciders($assignment), 'Approval waiting: '.config("approvals.workflows.$workflow.label"),
                $employee->display_name.' sent a request for your decision.', url('/approvals'), $assignment->id);
        }

        return $assignment;
    }

    /** The assignment a request is waiting on, if any. */
    public function current(string $workflow, int $subjectId): ?ApprovalAssignment
    {
        return ApprovalAssignment::withoutGlobalScopes()->where('workflow', $workflow)->where('subject_id', $subjectId)->where('status', 'pending')->latest('id')->first();
    }

    /**
     * Every step this request went through since it was last sent, oldest first.
     *
     * @return Collection<int, ApprovalAssignment>
     */
    public function trail(string $workflow, int $subjectId): Collection
    {
        $rows = ApprovalAssignment::withoutGlobalScopes()->with('decider', 'approver')->where('workflow', $workflow)->where('subject_id', $subjectId)->orderBy('id')->get();

        return $rows->slice(max(0, (int) $rows->keys()->last(fn ($i) => $rows[$i]->step === 1)))->values();
    }

    /**
     * The step after the current one, leaving out steps whose approver already approved this request.
     *
     * @return array{0: int, 1: ?array}|null [step number, route], null when the current step is the last
     */
    public function next(ApprovalAssignment $a, User $by): ?array
    {
        $employee = Employee::withoutGlobalScopes()->findOrFail($a->employee_id);
        $steps = $a->route ?? [];
        $skip = $this->rule($a->company_id, $a->workflow)->skip_duplicate;
        $exclude = $this->makers($a->workflow, $a->subject_id);
        $done = $this->trail($a->workflow, $a->subject_id)->where('status', 'approved')->pluck('decided_by')->push($by->id)->filter();
        for ($number = $a->step + 1; $number <= count($steps); $number++) {
            $route = $this->resolve($employee, $a->workflow, $steps[$number - 1], $exclude);
            $asked = match (true) {
                ! $route => collect(),
                $route['approver'] !== null => collect([$route['approver']->id]),
                $route['pool'] === 'role' => $this->roleHolders((int) $route['role_id'], $a->company_id)->pluck('id'),
                default => $this->hrPool($employee, $a->workflow, $exclude)->pluck('id'),
            };
            if (! ($skip && $asked->intersect($done)->isNotEmpty())) {
                return [$number, $route];
            }
        }

        return null;
    }

    /**
     * An approval at the current step: true when it moved to a next step, false when it was the last word and the caller
     * should apply the request. $final (an override) ends it here.
     */
    public function advance(string $workflow, int $subjectId, ?User $by, string $note = '', bool $final = false): bool
    {
        $a = $this->current($workflow, $subjectId);
        if (! $a || ! $by || $final || ! ($next = $this->next($a, $by))) {
            return false;
        }
        $employee = Employee::withoutGlobalScopes()->findOrFail($a->employee_id);
        $this->close($a, 'approved', $by, $note);
        $placed = $this->place($workflow, $subjectId, $employee, $a->route, ...$next);
        if ($employee->user_id) {
            $this->tell(User::find($employee->user_id), 'approval-progress', 'Approved by '.$by->name.', one more step',
                config("approvals.workflows.$workflow.label").': now with '.$this->label($placed).'.', url('/my-requests'));
        }

        return true;
    }

    /** Refuse a decision by anyone but the approver of the current step, checked again once the request is locked. */
    public function authorize(string $workflow, int $subjectId, User $by, bool $final = false): void
    {
        $a = $this->current($workflow, $subjectId);
        abort_if($a && ! ($final ? $this->mayOverride($by, $a) : $this->canDecide($by, $a)), 403, 'This request is not assigned to you, or it was already decided.');
    }

    /** May this user see to someone else's waiting request (reassign, or decide it over the approver's head)? Never their own. */
    public function mayManage(User $user, ApprovalAssignment $a, string $action): bool
    {
        $employee = Employee::withoutGlobalScopes()->find($a->employee_id);

        return $a->status === 'pending' && $user->company_id === $a->company_id && $employee && $employee->user_id !== $user->id
            && $user->hasPermission('approval_monitoring.'.$action) && Access::reaches($user, $employee, $a->workflow)
            && ! in_array($user->id, $this->makers($a->workflow, $a->subject_id), true)
            // What belongs to a Super Admin (requests of HR and Department Heads) stays with one.
            && ($user->isSuperAdmin() || (! $this->isForSuperAdmin($a) && $a->resolved_as !== 'super_admin'));
    }

    public function mayOverride(User $user, ApprovalAssignment $a): bool
    {
        return $this->mayManage($user, $a, 'override');
    }

    private function isForSuperAdmin(ApprovalAssignment $a): bool
    {
        return ($a->route[$a->step - 1]['type'] ?? null) === 'super_admin';
    }

    /** People a waiting request can be given to: active, not the requester or maker, and Super Admins only for what is theirs. @return Collection<int, User> */
    public function candidates(ApprovalAssignment $a): Collection
    {
        $employee = Employee::withoutGlobalScopes()->find($a->employee_id);
        $people = $this->isForSuperAdmin($a) ? User::superAdmins($a->company_id) : User::where('company_id', $a->company_id)->where('is_active', true)->orderBy('name')->get();

        return $people->filter(fn (User $u) => $this->eligible($u, $employee) && ! in_array($u->id, $this->makers($a->workflow, $a->subject_id), true))->values();
    }

    public function reassign(ApprovalAssignment $a, User $to, string $reason, User $by): void
    {
        abort_unless($this->mayManage($by, $a, 'reassign') && $this->candidates($a)->contains('id', $to->id), 403);
        $employee = Employee::withoutGlobalScopes()->find($a->employee_id);
        $before = $this->label($a);
        $a->update(['approver_id' => $to->id, 'pool' => null, 'role_id' => null, 'resolved_as' => 'reassigned', 'used_fallback' => false,
            'history' => [...($a->history ?? []), ['from' => $before, 'at' => now()->toDateTimeString(), 'by' => $by->name, 'reason' => $reason]]]);
        $this->log($a->company_id, 'Approval reassigned', $a->workflow, $employee, ['from' => $before, 'to' => $to->name, 'because' => $reason]);
        $this->notifyAll($this->deciders($a), 'Approval reassigned to you', $employee->display_name.'\'s waiting request now comes to you.', url('/approvals'), $a->id);
    }

    /** Ask everyone who can decide it to look at it. */
    public function remind(ApprovalAssignment $a): int
    {
        $people = $this->deciders($a);
        $this->notifyAll($people, 'Reminder: '.config("approvals.workflows.{$a->workflow}.label"), $a->employee->display_name.'\'s request still waits for your decision.', url('/approvals'), $a->id);

        return $people->count();
    }

    /** The approver needs to know something first. The request stays with them. */
    public function askInfo(ApprovalAssignment $a, string $question, User $by): void
    {
        abort_unless($this->canDecide($by, $a) && $a->employee->user_id && config("approvals.workflows.{$a->workflow}.own"), 403);
        $a->update(['info_question' => $question, 'info_reply' => null, 'info_asked_at' => now()]);
        $this->log($a->company_id, 'Approval information asked', $a->workflow, $a->employee, ['question' => $question]);
        $this->tell(User::find($a->employee->user_id), 'approval-info', $by->name.' needs more information', $question, url('/my-requests'));
    }

    public function replyInfo(ApprovalAssignment $a, string $reply, User $by): void
    {
        abort_unless($a->waitsForInfo() && $a->employee->user_id === $by->id, 403);
        $a->update(['info_reply' => $reply]);
        $this->log($a->company_id, 'Approval information given', $a->workflow, $a->employee, ['reply' => $reply]);
        $this->notifyAll($this->deciders($a), $a->employee->display_name.' answered your question', $reply, url('/approvals'), $a->id);
    }

    /**
     * Who each step finds for this employee, in words. For the simulator, the access preview and the request timeline.
     *
     * @return array<int, array{type: string, who: string, found: bool, fallback: bool}>
     */
    public function preview(Employee $employee, string $workflow, array $steps): array
    {
        return array_map(function (array $step) use ($employee, $workflow) {
            $step = ApprovalRule::step($step);
            $route = $this->resolve($employee, $workflow, $step);

            return ['type' => $this->typeLabel($route['resolved_as'] ?? $step['type']), 'found' => $route !== null, 'fallback' => $route['used_fallback'] ?? false,
                'who' => $route ? $this->label(new ApprovalAssignment(['approver_id' => $route['approver']?->id, 'pool' => $route['pool'], 'role_id' => $route['role_id'], 'resolved_as' => $route['resolved_as']])) : 'Nobody'];
        }, $steps);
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
            // Someone chose this approver by hand: only replace them when they can no longer decide.
            if ($assignment->resolved_as === 'reassigned' && $this->deciders($assignment)->isNotEmpty()) {
                continue;
            }
            $route = $this->resolve($employee, $assignment->workflow, $assignment->route[$assignment->step - 1] ?? null, $this->makers($assignment->workflow, $assignment->subject_id));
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
            // Nobody was found when it was sent: an HR approver added since can take it.
            $employee !== null && ($a->pool === 'hr' || $a->resolved_as === 'nobody') => $this->hrPool($employee, $a->workflow, $this->makers($a->workflow, $a->subject_id)),
            default => collect(),
        };
        $covering = $people->flatMap(fn (User $u) => ApprovalChain::cover($u, $a->workflow)->pluck('delegate'))->filter();

        $makers = $this->makers($a->workflow, $a->subject_id);

        return $people->merge($covering)->unique('id')->filter(fn (User $u) => $u->is_active && $u->id !== $employee?->user_id && ! in_array($u->id, $makers, true))->values();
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

        return $this->deciders($a)->contains('id', $user->id);
    }

    /** Waiting items this user is the approver for. @return Collection<int, ApprovalAssignment> */
    public function waitingFor(User $user): Collection
    {
        return ApprovalAssignment::withoutGlobalScopes()->with('employee')->where('company_id', $user->company_id)->where('status', 'pending')
            ->oldest()->get()->filter(fn (ApprovalAssignment $a) => $this->canDecide($user, $a))->values();
    }

    /** The request was decided: close its assignment and log who, noting when a delegate decided. */
    public function settle(string $workflow, int $subjectId, string $outcome, ?User $by, string $note = ''): void
    {
        if ($a = $this->current($workflow, $subjectId)) {
            $this->close($a, $outcome, $by, $note);
        }
    }

    private function close(ApprovalAssignment $a, string $outcome, ?User $by, string $note): void
    {
        $as = [];
        if ($by && $outcome !== 'withdrawn') {
            $covers = $a->approver_id && $by->id !== $a->approver_id && $this->canDecide($by, $a);
            $as = match (true) {
                $covers => ['decided as' => 'cover for '.User::find($a->approver_id)?->name],
                ! $this->canDecide($by, $a) => ['decided as' => 'override, instead of '.$this->label($a)],
                default => [],
            };
        }
        $a->update(['status' => $outcome, 'decided_by' => $by?->id, 'decided_at' => now(), 'note' => $note !== '' ? Str::limit($note, 990) : null]);
        $this->log($a->company_id, 'Approval '.$outcome, $a->workflow, Employee::withoutGlobalScopes()->find($a->employee_id),
            ['by' => $by?->name ?? 'System'] + $as + (count($a->route ?? []) > 1 ? ['step' => $a->step.' of '.count($a->route)] : []) + ($note !== '' ? ['note' => $note] : []));
    }

    public function label(ApprovalAssignment $a): string
    {
        return match (true) {
            $a->approver_id !== null => User::find($a->approver_id)?->name ?? 'Unknown',
            $a->pool === 'role' => 'Anyone with the '.(Role::withoutGlobalScopes()->find($a->role_id)?->name ?? 'selected').' role',
            $a->resolved_as === 'nobody' => 'Nobody found',
            $a->resolved_as === 'automatic' => 'Approved automatically',
            default => 'HR approvers',
        };
    }

    public function typeLabel(string $type): string
    {
        return config('approvals.approver_types')[$type] ?? ['reassigned' => 'Reassigned', 'nobody' => 'Nobody found', 'automatic' => 'Automatic'][$type] ?? $type;
    }

    private function notifyAll(Collection $users, string $title, string $body, string $url, int $assignmentId): void
    {
        foreach ($users as $user) {
            $this->tell($user, 'approval-assigned', $title, $body, $url, ['subject_type' => 'approval', 'subject_id' => $assignmentId]);
        }
    }

    private function tell(User $user, string $type, string $title, string $body, string $url, array $extra = []): void
    {
        DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'type' => $type, 'notifiable_type' => User::class, 'notifiable_id' => $user->id,
            'data' => ['title' => $title, 'body' => $body, 'action_url' => $url] + $extra]);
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
