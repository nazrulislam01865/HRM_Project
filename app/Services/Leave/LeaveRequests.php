<?php

namespace App\Services\Leave;

use App\Models\ApprovalAssignment;
use App\Models\ApprovalDelegation;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveRule;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\Periods;
use App\Support\Access;
use App\Support\LineManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Apply, withdraw, cancel and decide leave. Every balance movement goes through the ledger. */
class LeaveRequests
{
    public function __construct(private DayCounter $counter, private PlanResolver $plans, private Ledger $ledger, private ApprovalRouting $routing, private Entitlements $entitlements, private DayBuilder $attendance, private Periods $periods) {}

    /**
     * What a request would cost and why it cannot be sent, if it cannot.
     *
     * @return array{rule: ?LeaveRule, dates: array<int, string>, days: float, available: ?float, errors: array<int, string>}
     */
    public function preview(Employee $employee, int $typeId, string $from, string $to, bool $half, bool $hasFile = false, ?int $editing = null): array
    {
        $out = ['rule' => null, 'dates' => [], 'days' => 0.0, 'available' => null, 'errors' => []];
        $plan = $this->plans->planFor($employee);
        $rule = $plan?->rules()->with('type')->where('leave_type_id', $typeId)->first();
        if (! $rule || ! $rule->type->is_active) {
            $out['errors'][] = 'This leave type is not part of your leave plan.';

            return $out;
        }
        [$start, $end] = [Carbon::parse($from), Carbon::parse($to)];
        if ($end->lt($start)) {
            $out['errors'][] = 'The end date is before the start date.';

            return $out;
        }
        if ($start->year !== $end->year) {
            $out['errors'][] = 'Send one request for each calendar year.';

            return $out;
        }
        if ($start->diffInDays($end) > 366) {
            $out['errors'][] = 'The range is too long.';

            return $out;
        }
        $dates = $this->counter->charged($employee, $start, $end, $rule->count_off_days);
        $days = $half && $dates ? 0.5 : (float) count($dates);
        $out = ['rule' => $rule, 'dates' => $dates, 'days' => $days] + $out;
        $e = &$out['errors'];

        if ($half && (! $rule->type->half_day || ! $start->isSameDay($end))) {
            $e[] = 'A half day needs a single date and a leave type that allows half days.';
        }
        if (! $dates) {
            $e[] = 'These dates are all weekends or holidays.';
        }
        if (! $rule->allow_backdated && $start->lt(today())) {
            $e[] = 'Past dates are not allowed for this leave type.';
        } elseif ($rule->type->notice_days && $start->gte(today()) && today()->diffInDays($start) < $rule->type->notice_days) {
            $e[] = "Ask at least {$rule->type->notice_days} day(s) ahead.";
        }
        if ($rule->max_days !== null && $days > $rule->max_days) {
            $e[] = "At most {$rule->max_days} day(s) in one request.";
        }
        if ($rule->type->evidence_after_days !== null && $days > $rule->type->evidence_after_days && ! $hasFile) {
            $e[] = "Attach evidence for more than {$rule->type->evidence_after_days} day(s).";
        }
        $overlap = LeaveRequest::withoutGlobalScopes()->where('employee_id', $employee->id)->whereIn('status', LeaveRequest::ACTIVE)->when($editing, fn ($q) => $q->whereKeyNot($editing))
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get();
        // Two half days on one date add up to one day, so they are not an overlap.
        if ($overlap->isNotEmpty() && ! ($half && $overlap->count() === 1 && $overlap->first()->half_day)) {
            $e[] = 'You already have a request for some of these dates.';
        }
        if ($rule->annual_days !== null) {
            $out['available'] = $this->ledger->balance($employee->id, $typeId, $start->year)['available'];
            // The days an edited request holds are free again once it is replaced.
            $out['available'] += (float) LeaveRequest::withoutGlobalScopes()->whereKey($editing)->where(['employee_id' => $employee->id, 'leave_type_id' => $typeId, 'status' => 'pending'])->whereYear('start_date', $start->year)->value('days');
            if ($days > $out['available']) {
                $e[] = "Not enough balance: {$out['available']} day(s) available.";
            }
        }

        return $out;
    }

    /** Keep an application for later. It holds no days and nobody is asked yet. */
    public function draft(Employee $employee, array $data, ?LeaveRequest $draft = null): LeaveRequest
    {
        $rule = $this->plans->planFor($employee)?->rules()->where('leave_type_id', $data['type'])->first();
        if (! $rule) {
            throw ValidationException::withMessages(['form' => 'This leave type is not part of your leave plan.']);
        }
        $draft ??= new LeaveRequest(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'status' => 'draft']);
        $draft->fill(['leave_type_id' => $data['type'], 'leave_plan_id' => $rule->leave_plan_id, 'start_date' => $data['from'], 'end_date' => $data['to'], 'half_day' => $data['half'],
            'days' => 0, 'charged_dates' => [], 'reason' => $data['reason']] + ($data['path'] ? ['attachment_path' => $data['path'], 'attachment_name' => $data['file']] : []))->save();

        return $draft;
    }

    /**
     * $from: the draft this was, the waiting request it edits, or the rejected one it follows.
     *
     * @param  array{type: int, from: string, to: string, half: bool, reason: string, path: ?string, file: ?string}  $data
     */
    public function submit(Employee $employee, array $data, ?LeaveRequest $from = null): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $data, $from) {
            if ($from) {
                $from = $this->locked($from->id);
                abort_unless($from->employee_id === $employee->id && in_array($from->status, ['draft', 'pending', 'rejected'], true), 409, 'This request can no longer be changed.');
                $data = $data['path'] ? $data : ['path' => $from->attachment_path, 'file' => $from->attachment_name] + $data;
                if ($from->status === 'pending') {
                    $this->withdraw($from, 'Replaced by an edited request');
                } elseif ($from->status === 'draft') {
                    $from->delete();
                }
            }
            // One submission per employee at a time, so two cannot spend the same days.
            Employee::withoutGlobalScopes()->whereKey($employee->id)->lockForUpdate()->first();
            $this->periods->guard($employee->company_id, Carbon::parse($data['from']), Carbon::parse($data['to']));
            $p = $this->preview($employee, $data['type'], $data['from'], $data['to'], $data['half'], (bool) $data['path']);
            if ($p['errors']) {
                throw ValidationException::withMessages(['form' => $p['errors']]);
            }
            $request = LeaveRequest::withoutGlobalScopes()->create([
                'company_id' => $employee->company_id, 'employee_id' => $employee->id, 'leave_type_id' => $data['type'], 'leave_plan_id' => $p['rule']->leave_plan_id,
                'start_date' => $data['from'], 'end_date' => $data['to'], 'half_day' => $data['half'], 'days' => $p['days'], 'charged_dates' => $p['dates'],
                'reason' => $data['reason'], 'attachment_path' => $data['path'], 'attachment_name' => $data['file'], 'status' => 'pending', 'waiting_since' => now(),
                'replaces_id' => $from?->exists ? $from->id : null,
            ]);
            $this->post($request, 'reserve', $p['days']);
            $assignment = $this->routing->assign('leave_requests', $request->id, $employee);
            $this->log('Leave requested', $request);
            if ($assignment->status === 'approved') {
                $this->decide($request->id, true, '', null);
            }

            return $request;
        });
    }

    /** The employee takes a cancellation back before it is decided: the leave stays approved. */
    public function keep(LeaveRequest $request, string $note): void
    {
        DB::transaction(function () use ($request, $note) {
            $request = $this->locked($request->id);
            abort_unless($request->status === 'cancel_pending', 409, 'This was already decided.');
            $request->update(['status' => 'approved']);
            $this->routing->settle('leave_requests', $request->id, 'withdrawn', auth()->user(), $note);
            $this->log('Leave cancellation withdrawn', $request);
        });
    }

    public function withdraw(LeaveRequest $request, string $note = ''): void
    {
        DB::transaction(function () use ($request, $note) {
            $request = $this->locked($request->id);
            abort_unless($request->status === 'pending', 409, 'Only a pending request can be withdrawn.');
            $request->update(['status' => 'withdrawn']);
            $this->post($request, 'release', -$request->days);
            $this->routing->settle('leave_requests', $request->id, 'withdrawn', auth()->user(), $note);
            $this->log('Leave withdrawn', $request);
        });
    }

    public function requestCancel(LeaveRequest $request): void
    {
        DB::transaction(function () use ($request) {
            $request = $this->locked($request->id);
            abort_unless($request->status === 'approved' && $request->start_date->gt(today()), 409, 'Only approved leave that has not started can be cancelled.');
            $rule = LeaveRule::withoutGlobalScopes()->where(['leave_plan_id' => $request->leave_plan_id, 'leave_type_id' => $request->leave_type_id])->first();
            abort_if($rule && ! $rule->cancellable, 409, 'This leave type cannot be cancelled after approval.');
            $request->update(['status' => 'cancel_pending', 'waiting_since' => now()]);
            $assignment = $this->routing->assign('leave_requests', $request->id, $request->employee);
            $this->log('Leave cancellation requested', $request);
            if ($assignment->status === 'approved') {
                $this->decide($request->id, true, '', null);
            }
        });
    }

    /**
     * Decide the current step. The leave itself is decided at the last step, or at any step that rejects it.
     * Without $by the process needs no approval; $override approves this level in place of its approver.
     */
    public function decide(int $id, bool $approve, string $note, ?User $by, bool $override = false): void
    {
        DB::transaction(function () use ($id, $approve, $note, $by, $override) {
            $request = $this->locked($id);
            abort_unless(in_array($request->status, ['pending', 'cancel_pending'], true), 409, 'This request was already decided.');
            abort_if($by && $request->employee->user_id === $by->id, 403, 'Nobody decides their own request.');
            if ($by) {
                $this->routing->authorize('leave_requests', $id, $by, $override, $approve);
            }
            if ($approve && $this->routing->advance('leave_requests', $id, $by, $note, $override)) {
                return;
            }
            $cancel = $request->status === 'cancel_pending';
            if ($approve) {
                $this->periods->guard($request->company_id, $request->start_date, $request->end_date);
            }
            if ($cancel) {
                $request->status = $approve ? 'cancelled' : 'approved';
                if ($approve) {
                    $this->post($request, 'return', -$request->days);
                }
            } else {
                $request->status = $approve ? 'approved' : 'rejected';
                $this->post($request, 'release', -$request->days);
                if ($approve) {
                    $this->post($request, 'use', $request->days);
                }
            }
            $request->fill(['decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note ?: null])->save();
            $this->routing->settle('leave_requests', $id, $approve ? 'approved' : 'rejected', $by, $note);
            $this->log(($cancel ? 'Leave cancellation ' : 'Leave ').($approve ? 'approved' : 'rejected'), $request);
            $this->entitlements->syncStatuses($request->employee);
            // Days already counted as absent become leave.
            $this->attendance->rebuild(collect([$request->employee]), $request->start_date->toDateString(), $request->end_date->toDateString());
            $this->tell($request, $cancel, $approve, $by);
        });
    }

    /** Medical evidence: the employee, whoever may decide it now, and roles with "Medical evidence" in their field access. */
    public function maySeeEvidence(User $user, LeaveRequest $request): bool
    {
        if ($request->company_id !== $user->company_id) {
            return false;
        }
        if (Access::seesFields($user, $request->employee, 'medical')) {
            return true;
        }
        $assignment = $this->assignment($request);

        return $assignment !== null && ($assignment->approver_id === $user->id || $this->routing->canDecide($user, $assignment));
    }

    public function assignment(LeaveRequest $request): ?ApprovalAssignment
    {
        return ApprovalAssignment::withoutGlobalScopes()->where(['workflow' => 'leave_requests', 'subject_id' => $request->id])->latest('id')->first();
    }

    private function locked(int $id): LeaveRequest
    {
        return LeaveRequest::withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
    }

    private function post(LeaveRequest $request, string $kind, float $days): void
    {
        $this->ledger->post($request->employee, $request->leave_type_id, $request->start_date->year, $kind, $days, ['leave_request_id' => $request->id]);
    }

    private function tell(LeaveRequest $request, bool $cancel, bool $approve, ?User $by): void
    {
        $employee = $request->employee;
        $when = $request->start_date->format('d M').' to '.$request->end_date->format('d M Y');
        $title = ($cancel ? 'Leave cancellation ' : 'Leave ').($approve ? 'approved' : 'rejected');
        Notify::employee($employee, $title, "$when. ".($request->decision_note ?? ''), route('leave.mine'));
        if (LineManager::of($employee, 'leave_requests')?->id !== $by?->id) {
            LineManager::inform($employee, 'leave_requests', $title.': '.$employee->display_name, $when, route('leave.requests'));
        }
        $this->arrangeCover($request, $when, $approve, $cancel);
    }

    /** The delegate of an approver going on leave is told; an approver with nobody covering is asked to set a delegate. */
    private function arrangeCover(LeaveRequest $request, string $when, bool $approve, bool $cancel): void
    {
        $user = $request->employee->user_id ? User::find($request->employee->user_id) : null;
        if (! $approve || ! $user) {
            return;
        }
        // People this leave gives (or, when cancelled, no longer gives) approval rights to.
        User::$accessVersion++;
        $rules = ApprovalDelegation::withoutGlobalScopes()->where('approver_id', $user->id)->where('is_active', true)->get();
        if (! $request->half_day) {
            foreach ($rules->where('sync_leave', true)->where('notify', true) as $rule) {
                Notify::user($rule->delegate_id, $cancel ? 'Cover no longer needed' : 'You are covering for '.$user->name,
                    $cancel ? "{$user->name} cancelled their leave of $when." : "Their approvals come to you while they are on leave, $when.", route('approvals'));
            }
        }
        if (! $cancel && ! $user->isSuperAdmin() && $user->can('leave_requests.approve')
            && ! $rules->contains(fn ($d) => ($d->sync_leave && ! $request->half_day) || ($d->ends_on?->gte($request->end_date) && $d->starts_on->lte($request->start_date)))) {
            Notify::user($user->id, 'Arrange cover for your approvals', "You are away $when and have no delegate. Choose who decides for you.", route('delegations', ['from' => 'approvals']));
        }
    }

    private function log(string $event, LeaveRequest $request): void
    {
        AuditLog::record($event, 'Leave request', $request->employee->employee_code.' '.$request->employee->display_name, [
            'type' => $request->type->name, 'from' => $request->start_date->toDateString(), 'to' => $request->end_date->toDateString(), 'days' => $request->days]);
    }
}
