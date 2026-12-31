<?php

namespace App\Services;

use App\Models\AttendancePolicy;
use App\Models\AttendanceViolation;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeavePlan;
use App\Models\LeaveRule;
use App\Models\ProcessRequest;
use App\Models\User;
use App\Services\Attendance\Closing;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\Penalties;
use App\Services\Leave\Entitlements;
use App\Services\Leave\Notify;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes that wait for approval without a table of their own: a new employee's portal access, work details, a leave plan
 * or attendance policy going live, a penalty, closing a month and handing it to payroll. The change is stored, and made
 * when the last level approves it (at once when the process needs no approval).
 */
class ProcessRequests
{
    /** Records a policy publication may change. */
    private const RECORDS = ['leave_plan' => LeavePlan::class, 'leave_rule' => LeaveRule::class, 'attendance_policy' => AttendancePolicy::class];

    public function __construct(private ApprovalRouting $routing) {}

    /**
     * @param  array<string, mixed>  $payload  what to do once it is approved
     * @param  int|string|null  $subject  the record (id) or month (text) it is about: only one request at a time may wait for it
     */
    public function submit(string $process, string $title, ?Employee $employee, array $payload = [], int|string|null $subject = null): ProcessRequest
    {
        $by = auth()->user();

        return DB::transaction(function () use ($process, $title, $employee, $payload, $subject, $by) {
            DB::select('select pg_advisory_xact_lock(?, ?)', [7200, $by->company_id]);
            if ($subject !== null && $this->waiting($process, $subject)) {
                throw ValidationException::withMessages(['process' => 'This is already waiting for approval.']);
            }
            $request = ProcessRequest::create(['company_id' => $by->company_id, 'process' => $process, 'requester_id' => $by->id, 'employee_id' => $employee?->id, 'title' => $title, 'payload' => $payload,
                'subject_id' => is_int($subject) ? $subject : null, 'subject_key' => is_string($subject) ? $subject : null]);
            // A change about the company goes to the approvers of whoever asks.
            $assignment = $this->routing->assign('process_requests', $request->id, $employee ?? Employee::withoutGlobalScopes()->where('user_id', $by->id)->first(), $process);
            if ($assignment->status === 'approved') {
                $this->decide($request->id, true, '', null);
            }

            return $request->fresh();
        });
    }

    public function waiting(string $process, int|string $subject): ?ProcessRequest
    {
        return $this->about($process, $subject)->where('status', 'pending')->first();
    }

    public function isApproved(string $process, int|string $subject): bool
    {
        return $this->about($process, $subject)->where('status', 'approved')->exists();
    }

    private function about(string $process, int|string $subject)
    {
        return ProcessRequest::query()->where('process', $process)->where(is_int($subject) ? 'subject_id' : 'subject_key', $subject);
    }

    public function decide(int $id, bool $approve, string $note, ?User $by, bool $override = false): void
    {
        DB::transaction(function () use ($id, $approve, $note, $by, $override) {
            $request = ProcessRequest::withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
            abort_unless($request->status === 'pending', 409, 'This request was already decided.');
            if ($by) {
                $this->routing->authorize('process_requests', $id, $by, $override, $approve);
            }
            if ($approve && $this->routing->advance('process_requests', $id, $by, $note, $override)) {
                return;
            }
            if ($approve) {
                $this->carryOut($request, $note, $by ?? $request->requester);
            }
            $outcome = $approve ? 'approved' : 'rejected';
            $request->update(['status' => $outcome, 'decision_note' => $note ?: null, 'decided_at' => now()]);
            $this->routing->settle('process_requests', $id, $outcome, $by, $note);
            if ($by && $request->requester_id) {
                Notify::user($request->requester_id, config("approvals.processes.{$request->process}.label").' '.$outcome, trim($request->title.'. '.$note), route('my-requests'));
            }
        });
    }

    public function withdraw(ProcessRequest $request, string $note): void
    {
        DB::transaction(function () use ($request, $note) {
            $request = ProcessRequest::lockForUpdate()->findOrFail($request->id);
            abort_unless($request->status === 'pending' && $request->requester_id === auth()->id(), 409, 'Only your own waiting request can be withdrawn.');
            $request->update(['status' => 'withdrawn', 'decision_note' => $note]);
            $this->routing->settle('process_requests', $request->id, 'withdrawn', auth()->user(), $note);
        });
    }

    private function carryOut(ProcessRequest $request, string $note, User $by): void
    {
        $data = $request->payload;
        match ($request->process) {
            'onboarding' => session()->flash('status', app(EmployeeInvitation::class)->invite($request->employee)),
            'employment_change' => $this->changeWork($request->employee, $data['attributes']),
            'leave_policy', 'attendance_policy' => $this->publishRecord($request, $data),
            'deduction' => $this->postPenalty($request, $data, $note, $by),
            'closing' => app(Closing::class)->lock($request->company_id, Carbon::parse($request->subject_key), $data['note'], $request->requester ?? $by),
            // An approved handoff only opens the export.
            'payroll' => null,
        };
    }

    /** Portal access for a new employee: after approval when onboarding needs it. @return string what happened */
    public function onboard(Employee $employee): string
    {
        if ($employee->user_id || ! $this->routing->required($employee->company_id, 'onboarding')) {
            $this->routing->ensureOpen($employee->company_id, 'onboarding');

            return app(EmployeeInvitation::class)->invite($employee);
        }
        if ($this->waiting('onboarding', $employee->id)) {
            return 'The onboarding is already waiting for approval.';
        }
        $this->submit('onboarding', 'New employee '.$employee->employee_code.' '.$employee->display_name, $employee, [], $employee->id);

        return 'Sent for onboarding approval. The login is created and emailed once it is approved.';
    }

    /** @param array<string, mixed> $attributes @return array<int, string> the fields that changed */
    public function changeWork(Employee $employee, array $attributes): array
    {
        $employee->fill($attributes);
        if (in_array($employee->status, ['pre_join', 'active'], true)) {
            $employee->status = $employee->join_date->isFuture() ? 'pre_join' : 'active';
        }
        $changed = array_keys($employee->getDirty());
        $employee->save();
        // The login follows the work email and name.
        $employee->user?->update(['email' => $employee->work_email, 'name' => $employee->display_name]);
        if ($changed) {
            AuditLog::record('Employee work details updated', 'Employee', $employee->employee_code.' '.$employee->display_name, ['fields' => $changed]);
        }

        return $changed;
    }

    private function publishRecord(ProcessRequest $request, array $data): void
    {
        $model = self::RECORDS[$data['record']];
        $row = $data['id'] ? $model::withoutGlobalScopes()->where('company_id', $request->company_id)->find($data['id']) : new $model(['company_id' => $request->company_id]);
        if (! $row) {
            throw ValidationException::withMessages(['process' => 'The record was deleted since. Reject this request.']);
        }
        $row->fill($data['values'])->save();
        $data['record'] === 'attendance_policy' ? app(DayBuilder::class)->catchUp($request->company_id) : app(Entitlements::class)->run($request->company_id);
        AuditLog::record('Published after approval', 'Setup', $request->title);
    }

    private function postPenalty(ProcessRequest $request, array $data, string $note, User $by): void
    {
        $v = AttendanceViolation::withoutGlobalScopes()->find($request->subject_id);
        if (! $v || $v->dates !== $data['dates']) {
            throw ValidationException::withMessages(['process' => 'The attendance changed since this was sent. Reject it, so that HR can look again.']);
        }
        app(Penalties::class)->decide($v->id, true, $data['note'], $by, $data['as']);
    }

    /** @return array<int, array<string, string>> */
    public function cards(array $ids): array
    {
        return ProcessRequest::withoutGlobalScopes()->with('employee', 'requester')->whereIn('id', $ids)->get()->mapWithKeys(fn (ProcessRequest $r) => [$r->id => array_filter([
            'Request' => $r->title, 'Sent by' => $r->requester?->name, 'Reason' => $r->payload['note'] ?? null,
            'Change' => collect($r->payload['changes'] ?? [])->map(fn ($c) => $c['label'].': '.($c['from'] ?: 'empty').' → '.($c['to'] ?: 'empty'))->implode('; '),
        ])])->all();
    }
}
