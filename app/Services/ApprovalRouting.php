<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\ApprovalChain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Takes a request through the levels of its process (config/approvals.php, 'processes').
 *
 * At each level the system reads the employee's own record to find the approver, then checks that this person is active,
 * is not the one who asked, and holds "Approve" for the item with a data scope that reaches the employee. If not, the
 * backup is tried, then the "no eligible approver" setting; otherwise the request is held (blocked) and HR is told.
 * A delegate replaces an approver who is away, but only if they could approve it themself. A request keeps the levels
 * and safeguards it was sent with, whatever is published later. Every step is written to the audit log.
 */
class ApprovalRouting
{
    private const PEOPLE = ['reporting_manager', 'second_level_manager', 'department_head', 'specific_employee', 'super_admin'];

    /** Type => how a waiting request remembers that several people may take it. */
    private const POOLS = ['hr_representative' => 'hr', 'hr_manager' => 'hr_manager', 'branch_manager' => 'branch', 'system_role' => 'role', 'group' => 'group'];

    /** The saved setup of a process, or the shipped one until it is saved. */
    public function rule(int $companyId, string $process): ApprovalRule
    {
        return ApprovalRule::withoutGlobalScopes()->where('company_id', $companyId)->where('workflow', $process)->first() ?? ApprovalRule::shipped($companyId, $process);
    }

    /** Does this process ask for approval now? Not when it is processed directly or was never published. */
    public function required(int $companyId, string $process): bool
    {
        $rule = $this->rule($companyId, $process);

        return $rule->mode !== 'direct' && $rule->is_published;
    }

    /** Refuse a new request of a process that is switched off. */
    public function ensureOpen(int $companyId, string $process): void
    {
        if ($this->rule($companyId, $process)->mode === 'disabled') {
            throw ValidationException::withMessages(['process' => config("approvals.processes.$process.label").' is switched off. No new requests can be sent.']);
        }
    }

    /** Which process a stored request belongs to. */
    public function processOf(string $workflow, int $subjectId): string
    {
        $subject = config("approvals.workflows.$workflow.model")::withoutGlobalScopes()->find($subjectId);

        return match ($workflow) {
            'profile_changes' => $this->profileProcess($subject),
            'leave_requests' => $subject?->status === 'cancel_pending' ? 'leave_cancel' : 'leave',
            'balance_adjustments' => 'balance_adjustment',
            'attendance_corrections' => 'attendance_correction',
            'wfh_requests' => 'attendance_regularization',
            default => $subject->process,
        };
    }

    /** Uploads alone are a document change, once that process is published. */
    public function profileProcess(ProfileChangeRequest $request): string
    {
        $documents = collect($request->getAttribute('changes'))->pluck('key')->diff(['id_document', 'attachments'])->isEmpty();

        return $documents && $this->rule($request->company_id, 'document_change')->is_published ? 'document_change' : 'personal_change';
    }

    /**
     * What special cases can look at.
     *
     * @return array<string, mixed>
     */
    public function facts(string $workflow, int $subjectId, ?Employee $employee): array
    {
        $subject = config("approvals.workflows.$workflow.model")::withoutGlobalScopes()->find($subjectId);

        return ['days' => $subject?->getAttribute('days') === null ? null : abs((float) $subject->getAttribute('days')), 'leave_type' => $subject?->getAttribute('leave_type_id')] + $this->about($employee);
    }

    /** @return array<string, mixed> */
    private function about(?Employee $employee): array
    {
        return ['department' => $employee?->department_id, 'employment_type' => $employee?->employment_type, 'position' => $employee?->position_id];
    }

    /** Is this employee one of those the workflow applies to? The others take the shipped levels. */
    public function applies(array $settings, ?Employee $employee): bool
    {
        $values = array_map('strval', $settings['applies_values'] ?? []);

        return $employee === null || match ($settings['applies']) {
            'permanent' => $employee->employment_type === 'Permanent',
            'probation' => $employee->employment_type === 'Probation',
            'departments' => in_array((string) $employee->department_id, $values, true),
            'offices' => in_array((string) $employee->office_city, $values, true),
            'employees' => in_array((string) $employee->id, $values, true),
            default => true,
        };
    }

    /**
     * The levels a request takes: the normal ones, or what the first special case that fits says.
     *
     * @param  array<string, mixed>  $facts
     * @return array<int, array>
     */
    public function steps(?Employee $employee, string $process, array $facts = [], ?array $definition = null): array
    {
        $definition ??= $this->definitionFor($employee, $process);
        $facts += $this->about($employee);
        foreach ($definition['cases'] as $case) {
            $days = $facts['days'] ?? null;
            $fits = match ($case['field']) {
                'days_over' => $days !== null && $days > (float) $case['value'],
                'days_up_to' => $days !== null && $days <= (float) $case['value'],
                'days_exactly' => $days !== null && (float) $days === (float) $case['value'],
                default => ($facts[$case['field']] ?? null) !== null && (string) $facts[$case['field']] === (string) $case['value'],
            };
            if ($fits) {
                return $case['action'] === 'add' ? [...$definition['steps'], ...$case['steps']] : $case['steps'];
            }
        }

        return $definition['steps'];
    }

    /** @return array{steps: array<int, array>, cases: array<int, array>, settings: array<string, mixed>} */
    private function definitionFor(?Employee $employee, string $process): array
    {
        $companyId = $employee?->company_id ?? auth()->user()->company_id;
        $definition = $this->rule($companyId, $process)->inForce();

        return $this->applies($definition['settings'], $employee) ? $definition : ApprovalRule::shipped($companyId, $process)->definition();
    }

    /**
     * Who decides at a level. Null when nobody can.
     *
     * @param  array<int, int>  $exclude  users who may not decide it (whoever asked), besides the employee
     * @param  array<int, int>  $away  users to treat as unavailable, for the test screen
     * @return array{approver: ?User, pool: ?string, role_id: ?int, resolved_as: string, used_fallback: bool, users: Collection<int, User>}|null
     */
    public function resolve(?Employee $employee, string $process, ?array $step = null, array $exclude = [], string $missing = 'hold', array $away = [], ?int $companyId = null): ?array
    {
        $companyId ??= $employee?->company_id ?? auth()->user()->company_id;
        $step = ApprovalRule::step($step ?? $this->steps($employee, $process)[0]);
        $tries = [[$step['type'], $step['employee_id'], $step['role_id'], $step['group'], false], [$step['fallback_type'], $step['fallback_employee_id'], $step['fallback_role_id'], $step['fallback_group'], true]];
        if ($missing !== 'hold') {
            $tries[] = [$missing, null, null, null, true];
        }
        foreach ($tries as [$type, $employeeId, $roleId, $group, $fallback]) {
            if (! $type) {
                continue;
            }
            $named = $this->named($companyId, $type, $employee, $employeeId, $roleId, $group);
            $able = $this->able($named, $employee, $process, $exclude, $away);
            // Where every member has to agree, every member must be able to.
            if ($able->isEmpty() || ($type === 'group' && $step['group_mode'] === 'all' && $able->count() < $named->count())) {
                continue;
            }

            return ['approver' => in_array($type, self::PEOPLE, true) ? $named->first() : null, 'pool' => self::POOLS[$type] ?? null, 'role_id' => $roleId,
                'resolved_as' => $type, 'used_fallback' => $fallback, 'users' => $able];
        }

        return null;
    }

    /** The people a type names for this employee, whether or not they may approve. @return Collection<int, User> */
    private function named(int $companyId, string $type, ?Employee $employee, ?int $employeeId, ?int $roleId, ?string $group): Collection
    {
        $department = $employee?->department_id ? Department::withoutGlobalScopes()->find($employee->department_id) : null;
        $one = fn (?int $id) => collect([$this->userOf($id)])->filter()->values();

        return match ($type) {
            'reporting_manager' => $one($employee?->reporting_manager_id),
            'second_level_manager' => $one($employee?->reporting_manager_id ? Employee::withoutGlobalScopes()->whereKey($employee->reporting_manager_id)->value('reporting_manager_id') : null),
            'department_head' => $one($department?->head_id),
            'specific_employee' => $one($employeeId),
            'super_admin' => User::superAdmins($companyId)->take(1),
            'hr_representative' => self::hrAdministrators($companyId),
            'system_role' => $roleId ? self::holders($companyId, fn (Role $r) => $r->id === $roleId) : collect(),
            'hr_manager' => $this->byPosition($companyId, 'hr manager'),
            'branch_manager' => $employee?->office_city ? $this->byPosition($companyId, 'branch manager', $employee->office_city) : collect(),
            'group' => $this->group($companyId, (string) $group),
            default => collect(),
        };
    }

    /** @return Collection<int, User> */
    public static function hrAdministrators(int $companyId): Collection
    {
        return self::holders($companyId, fn (Role $r) => $r->slug === 'admin');
    }

    /** Active users who hold a role today, as their main role or beside it. @return Collection<int, User> */
    private static function holders(int $companyId, \Closure $is): Collection
    {
        return User::where('company_id', $companyId)->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (User $u) => collect($u->accessGrants())->contains(fn ($g) => $g['role']->is_active !== false && $is($g['role'])))->values();
    }

    /** @return Collection<int, User> */
    private function byPosition(int $companyId, string $position, ?string $office = null): Collection
    {
        return User::whereIn('id', Employee::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('archived_at')->whereNotNull('user_id')->when($office, fn ($q) => $q->where('office_city', $office))
            ->whereHas('position', fn (Builder $q) => $q->withoutGlobalScopes()->whereRaw('lower(name) = ?', [$position]))->select('user_id'))->orderBy('id')->get();
    }

    /** HR Review Group: HR Administrators and HR Executives. Management Review Group: department heads and Super Administrators. @return Collection<int, User> */
    private function group(int $companyId, string $group): Collection
    {
        if ($group === 'management') {
            $heads = Department::withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)->whereNotNull('head_id')->pluck('head_id');

            return User::whereIn('id', Employee::withoutGlobalScopes()->whereIn('id', $heads)->whereNotNull('user_id')->select('user_id'))->get()->concat(User::superAdmins($companyId))->unique('id')->values();
        }

        return self::holders($companyId, fn (Role $r) => in_array($r->slug, ['admin', 'hr-executive'], true));
    }

    private function userOf(?int $employeeId): ?User
    {
        $userId = $employeeId ? Employee::withoutGlobalScopes()->whereKey($employeeId)->value('user_id') : null;

        return $userId ? User::find($userId) : null;
    }

    /** Those who may approve it, each replaced by their delegate when they are away. @return Collection<int, User> */
    private function able(Collection $named, ?Employee $employee, string $process, array $exclude = [], array $away = []): Collection
    {
        return $named->map(function (User $u) use ($employee, $process, $exclude, $away) {
            $delegate = ApprovalChain::cover($u, $process)->pluck('delegate')->first(fn (User $d) => $this->eligible($d, $employee, $process, $exclude, $away));

            return $delegate ?? ($this->eligible($u, $employee, $process, $exclude, $away) ? $u : null);
        })->filter()->unique('id')->values();
    }

    /** Active, not the one who asked, and allowed to approve this item for this employee. */
    public function eligible(User $user, ?Employee $employee, string $process, array $exclude = [], array $away = []): bool
    {
        return $user->is_active && ! in_array($user->id, [...$exclude, ...$away], true) && ($employee === null || ($user->company_id === $employee->company_id && $user->id !== $employee->user_id))
            && $user->may(config("approvals.processes.$process.item").'.approve', $employee);
    }

    /**
     * Send a new request to its first level. Replaces a waiting assignment of the same request. An assignment that comes back
     * "approved" means the process needs no approval: the caller applies the request.
     */
    public function assign(string $workflow, int $subjectId, ?Employee $employee, ?string $process = null): ApprovalAssignment
    {
        $process ??= $this->processOf($workflow, $subjectId);
        $companyId = $employee?->company_id ?? auth()->user()->company_id;
        $this->ensureOpen($companyId, $process);
        $before = $this->current($workflow, $subjectId);
        $before?->delete();
        $new = ['company_id' => $companyId, 'workflow' => $workflow, 'process' => $process, 'subject_id' => $subjectId, 'employee_id' => $employee?->id, 'requester_id' => auth()->id() ?? $employee?->user_id];
        if (! $this->required($companyId, $process)) {
            $this->log($companyId, 'Processed without approval', $process, $employee, ['reason' => 'this process needs no approval']);

            return ApprovalAssignment::withoutGlobalScopes()->create($new + ['resolved_as' => 'automatic', 'status' => 'approved', 'decided_at' => now(), 'route' => []]);
        }
        $definition = $this->definitionFor($employee, $process);

        return $this->place($new + ['route' => $this->steps($employee, $process, $this->facts($workflow, $subjectId, $employee), $definition), 'settings' => $definition['settings']], $employee, 1);
    }

    /** Put a request in front of the people of one level and tell them, or hold it when there is nobody. */
    private function place(array $request, ?Employee $employee, int $number, ?array $route = null): ApprovalAssignment
    {
        $exclude = array_filter([$request['requester_id']]);
        $route ??= $this->resolve($employee, $request['process'], $request['route'][$number - 1], $exclude, $request['settings']['missing'] ?? 'hold', companyId: $request['company_id']);
        $assignment = ApprovalAssignment::withoutGlobalScopes()->create($request + ['approver_id' => ($route['approver'] ?? null)?->id, 'pool' => $route['pool'] ?? null, 'role_id' => $route['role_id'] ?? null,
            'resolved_as' => $route['resolved_as'] ?? 'nobody', 'used_fallback' => $route['used_fallback'] ?? false, 'step' => $number]);
        if (! $route) {
            $this->hold($assignment);

            return $assignment;
        }
        $steps = count($request['route']);
        $this->log($assignment->company_id, 'Approval assigned', $assignment->process, $employee, ['approver' => $this->label($assignment), 'type' => $this->typeLabel($assignment->resolved_as)]
            + ($steps > 1 ? ['level' => $number.' of '.$steps] : []) + ($assignment->used_fallback ? ['backup used' => 'yes'] : []));
        $this->notifyAll($route['users'], 'Approval waiting: '.$assignment->processLabel(), $assignment->about().' sent a request for your decision.', url('/approvals'), $assignment->id);

        return $assignment;
    }

    /** Nobody can decide it: tell those who can put it right. */
    private function hold(ApprovalAssignment $a): void
    {
        $this->log($a->company_id, 'Approval blocked', $a->process, $a->employee, ['level' => $a->step, 'reason' => 'no eligible approver with permission and scope']);
        $people = self::hrAdministrators($a->company_id)->concat(User::superAdmins($a->company_id))->unique('id');
        $this->notifyAll($people, 'Request on hold: '.$a->processLabel(), 'No one can approve level '.$a->step.' of the request of '.$a->about().'. Reassign it or correct the setup.', url('/approval-monitoring'), $a->id);
    }

    /** The assignment a request is waiting on, if any. */
    public function current(string $workflow, int $subjectId): ?ApprovalAssignment
    {
        return ApprovalAssignment::withoutGlobalScopes()->where('workflow', $workflow)->where('subject_id', $subjectId)->where('status', 'pending')->latest('id')->first();
    }

    /**
     * Every level this request went through since it was last sent, oldest first.
     *
     * @return Collection<int, ApprovalAssignment>
     */
    public function trail(string $workflow, int $subjectId): Collection
    {
        $rows = ApprovalAssignment::withoutGlobalScopes()->with('decider', 'approver')->where('workflow', $workflow)->where('subject_id', $subjectId)->orderBy('id')->get();

        return $rows->slice(max(0, (int) $rows->keys()->last(fn ($i) => $rows[$i]->step === 1)))->values();
    }

    /** Users who may never decide this request. @return array<int, int> */
    private function excluded(ApprovalAssignment $a): array
    {
        return array_values(array_filter([$a->requester_id, $a->employee?->user_id]));
    }

    /**
     * The level after the current one, leaving out a level that would ask the same person again at once.
     *
     * @return array{0: int, 1: ?array}|null [level, who], null when the current level is the last
     */
    public function next(ApprovalAssignment $a, User $by): ?array
    {
        $steps = $a->route ?? [];
        for ($number = $a->step + 1; $number <= count($steps); $number++) {
            $route = $this->resolve($a->employee, $a->process, $steps[$number - 1], $this->excluded($a), $a->settings['missing'] ?? 'hold', companyId: $a->company_id);
            if (($a->settings['duplicate'] ?? true) && $route && $route['users']->contains('id', $by->id) && $a->level()['group_mode'] !== 'all') {
                continue;
            }

            return [$number, $route];
        }

        return null;
    }

    /**
     * An approval at the current level: true when others still have to approve, false when it was the last word and the
     * caller should apply the request. An override approves this level only.
     */
    public function advance(string $workflow, int $subjectId, ?User $by, string $note = '', bool $override = false): bool
    {
        $a = $this->current($workflow, $subjectId);
        if (! $a || ! $by) {
            return false;
        }
        if ($a->pool === 'group' && $a->level()['group_mode'] === 'all' && ! $override) {
            $agreed = array_values(array_unique([...($a->approvals ?? []), $by->id]));
            $a->update(['approvals' => $agreed]);
            if ($this->members($a)->pluck('id')->diff($agreed)->isNotEmpty()) {
                $this->log($a->company_id, 'Approval by a group member', $a->process, $a->employee, ['by' => $by->name] + ($note !== '' ? ['note' => $note] : []));

                return true;
            }
        }
        $next = $this->next($a, $by);
        for ($skipped = $a->step + 1; $skipped < ($next[0] ?? count($a->route ?? []) + 1); $skipped++) {
            $this->log($a->company_id, 'Approval level skipped', $a->process, $a->employee, ['level' => $skipped, 'reason' => $by->name.' already approved the level before it']);
        }
        if (! $next) {
            return false;
        }
        $this->close($a, 'approved', $by, $note);
        $placed = $this->place($a->only(['company_id', 'workflow', 'process', 'subject_id', 'employee_id', 'requester_id', 'route', 'settings']), $a->employee, ...$next);
        if ($to = User::find($a->requester_id)) {
            $this->tell($to, 'approval-progress', 'Approved by '.$by->name.', one more level', $a->processLabel().': now with '.$this->label($placed).'.', url('/my-requests'));
        }

        return true;
    }

    /** Refuse a decision by anyone but the approver of the current level, checked again once the request is locked. */
    public function authorize(string $workflow, int $subjectId, User $by, bool $override = false, bool $approve = true): void
    {
        $a = $this->current($workflow, $subjectId);
        abort_if($a && ! ($override ? $this->mayOverride($by, $a) : $this->canDecide($by, $a)), 403, 'This request is not assigned to you, or it was already decided.');
        abort_if($a && ! $approve && ! $this->mayAct($by, $a, 'reject'), 403, 'Your role does not include rejecting this.');
    }

    /** "reject" and "request_information" are actions of their own. */
    public function mayAct(User $user, ApprovalAssignment $a, string $action): bool
    {
        return $user->may(config("approvals.processes.{$a->process}.item").'.'.$action, $a->employee);
    }

    /** May this user move someone else's waiting request along (reassign, escalate, remind)? Never their own. */
    public function mayManage(User $user, ApprovalAssignment $a): bool
    {
        return $a->status === 'pending' && $user->company_id === $a->company_id && ! in_array($user->id, $this->excluded($a), true) && $user->may('approval_monitoring.reassign', $a->employee);
    }

    /** Only a Super Administrator approves a level in place of its approver. */
    public function mayOverride(User $user, ApprovalAssignment $a): bool
    {
        return $a->status === 'pending' && $user->company_id === $a->company_id && $user->isSuperAdmin() && ! in_array($user->id, $this->excluded($a), true);
    }

    /** People a waiting request can be given to: anyone who could approve it. @return Collection<int, User> */
    public function candidates(ApprovalAssignment $a): Collection
    {
        return User::where('company_id', $a->company_id)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $this->eligible($u, $a->employee, $a->process, $this->excluded($a)))->values();
    }

    public function reassign(ApprovalAssignment $a, User $to, string $reason, User $by): void
    {
        abort_unless($this->mayManage($by, $a) && $this->candidates($a)->contains('id', $to->id), 403);
        $this->move($a, ['approver_id' => $to->id, 'pool' => null, 'role_id' => null, 'resolved_as' => 'reassigned', 'used_fallback' => false], 'Approval reassigned', $reason, $by);
    }

    /**
     * Send a waiting request to the escalation authority of its level, or hold it when there is none.
     *
     * @return bool did someone receive it?
     */
    public function escalate(ApprovalAssignment $a, string $reason, ?User $by = null): bool
    {
        abort_if($by && ! $this->mayManage($by, $a), 403);
        $type = $a->level()['escalate_to'];
        $found = $this->resolve($a->employee, $a->process, ['type' => $type], $this->excluded($a), companyId: $a->company_id);
        $this->move($a, $found
            ? ['approver_id' => $found['approver']?->id, 'pool' => $found['pool'], 'role_id' => null, 'resolved_as' => $type, 'used_fallback' => false, 'escalated_at' => now(), 'reminded_at' => null]
            : ['approver_id' => null, 'pool' => null, 'role_id' => null, 'resolved_as' => 'nobody', 'used_fallback' => false, 'escalated_at' => now()], 'Approval escalated', $reason, $by);

        return $found !== null;
    }

    private function move(ApprovalAssignment $a, array $to, string $event, string $reason, ?User $by): void
    {
        $before = $this->label($a);
        $a->update($to + ['approvals' => null, 'history' => [...($a->history ?? []), ['from' => $before, 'at' => now()->toDateTimeString(), 'by' => $by?->name ?? 'System', 'event' => $event, 'reason' => $reason]]]);
        $this->log($a->company_id, $event, $a->process, $a->employee, ['from' => $before, 'to' => $this->label($a), 'because' => $reason]);
        $a->isBlocked() ? $this->hold($a) : $this->notifyAll($this->deciders($a), $event.': '.$a->processLabel(), 'The waiting request of '.$a->about().' now comes to you.', url('/approvals'), $a->id);
    }

    /** Ask everyone who can decide it to look at it. */
    public function remind(ApprovalAssignment $a): int
    {
        $people = $this->deciders($a);
        $this->notifyAll($people, 'Reminder: '.$a->processLabel(), 'The request of '.$a->about().' still waits for your decision.', url('/approvals'), $a->id);

        return $people->count();
    }

    /** The approver needs to know something first. The clock stops until the person who asked sends it again. */
    public function askInfo(ApprovalAssignment $a, string $question, User $by): void
    {
        abort_unless($this->canDecide($by, $a) && $this->mayAct($by, $a, 'request_information') && $a->requester_id, 403);
        $a->update(['info_question' => $question, 'info_reply' => null, 'info_asked_at' => now()]);
        $this->log($a->company_id, 'Approval information asked', $a->process, $a->employee, ['by' => $by->name, 'question' => $question]);
        $this->tell(User::find($a->requester_id), 'approval-info', $by->name.' needs more information', $question, url('/my-requests'));
    }

    /** The answer sends the request through its approval again, by the setup in force now. */
    public function resubmit(ApprovalAssignment $a, string $reply, User $by): void
    {
        abort_unless($a->waitsForInfo() && $a->requester_id === $by->id, 403);
        $this->ensureOpen($a->company_id, $a->process);
        $question = $a->info_question;
        $a->update(['info_reply' => $reply]);
        $this->log($a->company_id, 'Request sent again', $a->process, $a->employee, ['reply' => $reply]);
        $new = $this->assign($a->workflow, $a->subject_id, $a->employee, $a->process);
        $new->update(['info_question' => $question, 'info_reply' => $reply, 'info_asked_at' => $a->info_asked_at]);
        if ($new->status === 'approved') {
            app(ApprovalDecision::class)->apply($new);
        }
    }

    /**
     * Who each level finds for this employee, in words. For the test screen, the access preview and the request timeline.
     *
     * @param  array<int, int>  $exclude
     * @param  array<int, int>  $away
     * @return array<int, array{type: string, who: string, found: bool, fallback: bool, skipped: bool, why: string}>
     */
    public function preview(?Employee $employee, string $process, array $steps, array $exclude = [], array $settings = [], array $away = []): array
    {
        $settings += config('approvals.settings');
        $last = null;

        return array_map(function (array $step) use ($employee, $process, $exclude, $settings, $away, &$last) {
            $step = ApprovalRule::step($step);
            $route = $this->resolve($employee, $process, $step, $exclude, $settings['missing'], $away);
            $names = $route ? $route['users']->pluck('name') : collect();
            // The same single person twice in a row is asked once.
            $skipped = $settings['duplicate'] && $route && $last !== null && $route['users']->contains('id', $last);
            if ($route && ! $skipped) {
                $last = $route['users']->count() === 1 ? $route['users']->first()->id : null;
            }

            return ['type' => $this->stepLabel($step), 'found' => $route !== null, 'fallback' => $route['used_fallback'] ?? false, 'skipped' => $skipped,
                'who' => $route ? $names->take(3)->implode(', ').($names->count() > 3 ? ' +'.($names->count() - 3) : '') : 'Nobody',
                'why' => match (true) {
                    ! $route => 'No eligible approver with permission and scope.',
                    $skipped => 'Same person as the level before: asked once.',
                    $route['used_fallback'] => $this->typeLabel($step['type']).' cannot approve it, so the backup ('.$this->typeLabel($route['resolved_as']).') does.',
                    default => 'Active, allowed to approve, and the scope covers this employee.',
                }];
        }, $steps);
    }

    /** "Specific role: Auditor", "HR Review Group (all members)"... */
    public function stepLabel(array $step, string $prefix = ''): string
    {
        return match ($step[$prefix.'type'] ?? null) {
            null => 'None',
            'system_role' => (string) (Role::withoutGlobalScopes()->find($step[$prefix.'role_id'])?->name ?? 'Specific role'),
            'specific_employee' => (string) (Employee::withoutGlobalScopes()->find($step[$prefix.'employee_id'])?->display_name ?? 'Specific user'),
            'group' => config('approvals.groups')[$step[$prefix.'group']] ?? 'Approval group',
            default => $this->typeLabel($step[$prefix.'type']),
        };
    }

    /**
     * Requests keep their approver when a reporting manager changes. Only those nobody can decide any more, or that were
     * on hold, are looked at again.
     */
    public function reassignPending(?Employee $employee = null, string $because = 'the approver can no longer decide it', ?int $companyId = null): int
    {
        $moved = 0;
        $waiting = ApprovalAssignment::withoutGlobalScopes()->with('employee')->where('status', 'pending')->whereNotNull('process')
            ->when($employee, fn ($q) => $q->where('employee_id', $employee->id))->when($companyId, fn ($q) => $q->where('company_id', $companyId))->get();
        foreach ($waiting as $a) {
            if ($this->deciders($a)->isNotEmpty() || ! ($route = $this->resolve($a->employee, $a->process, $a->level(), $this->excluded($a), $a->settings['missing'] ?? 'hold', companyId: $a->company_id))) {
                continue;
            }
            $this->move($a, ['approver_id' => $route['approver']?->id, 'pool' => $route['pool'], 'role_id' => $route['role_id'], 'resolved_as' => $route['resolved_as'], 'used_fallback' => $route['used_fallback']],
                'Approval reassigned', $because, auth()->user());
            $moved++;
        }

        return $moved;
    }

    /** Everyone the level asks, able to approve today (a delegate in place of whoever is away). @return Collection<int, User> */
    private function members(ApprovalAssignment $a): Collection
    {
        $step = $a->level();
        $prefix = $a->used_fallback ? 'fallback_' : '';
        $named = match (true) {
            $a->approver_id !== null => User::whereKey($a->approver_id)->get(),
            $a->pool !== null && ($type = array_search($a->pool, self::POOLS, true)) => $this->named($a->company_id, $type, $a->employee, null, $a->role_id, $step[$prefix.'group'] ?? null),
            default => collect(),
        };

        return $this->able($named, $a->employee, (string) $a->process, $this->excluded($a));
    }

    /** People who may decide this assignment right now. @return Collection<int, User> */
    public function deciders(ApprovalAssignment $a): Collection
    {
        return $this->members($a)->whereNotIn('id', $a->approvals ?? [])->values();
    }

    /** May this user decide this assignment? Waiting, with them (or with someone they cover for) and never their own request. */
    public function canDecide(User $user, ApprovalAssignment $a): bool
    {
        return $a->status === 'pending' && $a->process !== null && $user->company_id === $a->company_id && $this->deciders($a)->contains('id', $user->id);
    }

    /** Waiting items this user is the approver for. @return Collection<int, ApprovalAssignment> */
    public function waitingFor(User $user): Collection
    {
        $processes = array_keys(array_filter(config('approvals.processes'), fn ($p) => $user->may($p['item'].'.approve')));

        return ApprovalAssignment::withoutGlobalScopes()->with('employee')->where('company_id', $user->company_id)->where('status', 'pending')->whereIn('process', $processes)
            ->oldest()->get()->filter(fn (ApprovalAssignment $a) => $this->canDecide($user, $a))->values();
    }

    /** The request was decided: close its assignment and log who, noting when a delegate or a Super Administrator decided. */
    public function settle(string $workflow, int $subjectId, string $outcome, ?User $by, string $note = ''): void
    {
        if ($a = $this->current($workflow, $subjectId)) {
            $this->close($a, $outcome, $by, $note);
        }
    }

    private function close(ApprovalAssignment $a, string $outcome, ?User $by, string $note): void
    {
        $as = [];
        if ($by && in_array($outcome, ['approved', 'rejected'], true)) {
            $able = $this->members($a)->contains('id', $by->id);
            $as = match (true) {
                ! $able => ['decided as' => 'override, instead of '.$this->label($a)],
                $a->approver_id && $by->id !== $a->approver_id => ['decided as' => 'delegate of '.User::find($a->approver_id)?->name],
                default => [],
            };
        }
        $a->update(['status' => $outcome, 'decided_by' => $by?->id, 'decided_at' => now(), 'note' => $note !== '' ? Str::limit($note, 990) : null]);
        $this->log($a->company_id, 'Approval '.$outcome, (string) $a->process, $a->employee,
            ['by' => $by?->name ?? 'System'] + $as + (count($a->route ?? []) > 1 ? ['level' => $a->step.' of '.count($a->route)] : []) + ($note !== '' ? ['reason' => $note] : []));
    }

    public function label(ApprovalAssignment $a): string
    {
        return match (true) {
            $a->approver_id !== null => User::find($a->approver_id)?->name ?? 'Unknown',
            $a->resolved_as === 'nobody' => 'Nobody found',
            $a->resolved_as === 'automatic' => 'No approval needed',
            $a->pool === 'role' => 'Anyone with the '.(Role::withoutGlobalScopes()->find($a->role_id)?->name ?? 'selected').' role',
            $a->pool === 'group' => $this->stepLabel($a->level(), $a->used_fallback ? 'fallback_' : ''),
            default => $this->typeLabel($a->resolved_as),
        };
    }

    public function typeLabel(string $type): string
    {
        return config('approvals.approver_types')[$type] ?? ['reassigned' => 'Reassigned', 'nobody' => 'Nobody found', 'automatic' => 'No approval needed', 'super_admin' => 'Super Administrator'][$type] ?? $type;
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

    private function log(int $companyId, string $event, string $process, ?Employee $employee, array $changes): void
    {
        $label = config("approvals.processes.$process.label", $process).($employee ? ' – '.$employee->employee_code.' '.$employee->display_name : '');
        if (auth()->check() && auth()->user()->company_id === $companyId) {
            AuditLog::record($event, 'Approval', $label, $changes);

            return;
        }
        AuditLog::create(['company_id' => $companyId, 'actor_name' => 'System', 'event' => $event, 'record_type' => 'Approval', 'record_label' => $label, 'changes' => $changes]);
    }
}
