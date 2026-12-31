<?php

namespace App\Services\Attendance;

use App\Models\AttendanceClosing;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendanceViolation;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** LA-23 and LA-24: close a month once nothing is waiting, then hand its adjustment days to payroll. Days, never money. */
class Closing
{
    public function __construct(private Periods $periods, private Penalties $penalties) {}

    /** A month is over when it has ended in every time zone. */
    public function isOver(CarbonInterface $month): bool
    {
        return now()->subHours(12)->toDateString() > $month->copy()->endOfMonth()->toDateString();
    }

    /** What still has to be decided before the month can close. @return array<string, int> */
    public function waiting(int $companyId, CarbonInterface $month): array
    {
        [$from, $to] = [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()];
        $here = fn ($q) => $q->where('company_id', $companyId)->whereHas('employee', fn ($e) => $e->whereNull('archived_at'));

        return [
            'leave' => $here(LeaveRequest::withoutGlobalScopes())->whereIn('status', ['pending', 'cancel_pending'])->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->count(),
            'corrections' => $here(AttendanceCorrection::withoutGlobalScopes())->where('status', 'pending')->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->count(),
            'penalties' => AttendanceViolation::withoutGlobalScopes()->where('company_id', $companyId)->whereDate('month', $from)->where('status', 'pending')->count(),
        ];
    }

    /** Not blocking, but worth a look before closing. @return array<string, int> */
    public function overview(int $companyId, CarbonInterface $month): array
    {
        $counts = AttendanceDay::withoutGlobalScopes()->where('company_id', $companyId)->whereDate('work_date', '>=', $month->copy()->startOfMonth())->whereDate('work_date', '<=', $month->copy()->endOfMonth())
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['Days counted' => (int) $counts->sum(), 'Late' => (int) ($counts['late'] ?? 0), 'Absent' => (int) ($counts['absent'] ?? 0), 'Missing check-out' => (int) ($counts['missing_checkout'] ?? 0)];
    }

    /** Refuse a month that cannot be closed now, before anyone is asked to approve it. */
    public function ensureReady(int $companyId, CarbonInterface $month): void
    {
        if (! $this->isOver($month)) {
            $this->refuse('This month is not over yet.');
        }
        if ($this->periods->isClosed($companyId, $month)) {
            $this->refuse('This month is already closed.');
        }
        // Counts the days that are missing and proposes what the rules ask for, so nothing is forgotten. New proposals stay even when closing is refused.
        $this->penalties->evaluate($companyId, $month);
        $this->ensureNothingWaits($companyId, $month);
    }

    private function ensureNothingWaits(int $companyId, CarbonInterface $month): void
    {
        $waiting = array_sum($this->waiting($companyId, $month));
        if ($waiting) {
            $this->refuse("$waiting item(s) are still waiting for a decision. Decide them first.");
        }
    }

    public function lock(int $companyId, CarbonInterface $month, string $note, User $by): void
    {
        $this->ensureReady($companyId, $month);

        DB::transaction(function () use ($companyId, $month, $note, $by) {
            // Waits for changes in progress and holds new ones back (Periods::guard).
            Company::whereKey($companyId)->lockForUpdate()->first();
            abort_if($this->periods->isClosed($companyId, $month), 409, 'This month is already closed.');
            $this->ensureNothingWaits($companyId, $month);
            $this->record($companyId, $month, 'lock', $note, $by);
        });
    }

    public function reopen(int $companyId, CarbonInterface $month, string $note, User $by): void
    {
        DB::transaction(function () use ($companyId, $month, $note, $by) {
            Company::whereKey($companyId)->lockForUpdate()->first();
            abort_unless($this->periods->isClosed($companyId, $month), 409, 'This month is not closed.');
            $this->record($companyId, $month, 'reopen', $note, $by);
        });
    }

    /** The file always holds the whole month, so a second one replaces the first. */
    public function exported(int $companyId, CarbonInterface $month, int $rows, User $by): void
    {
        abort_unless($this->periods->isClosed($companyId, $month), 409, 'Close the month first.');
        $this->record($companyId, $month, 'export', "$rows row(s)", $by);
    }

    /** Was this month exported since it was last closed? */
    public function isExported(int $companyId, CarbonInterface $month): bool
    {
        return $this->history($companyId, $month)->first()?->action === 'export';
    }

    /** What an approved payroll handoff belongs to: this closing of the month. Reopening it needs a new approval. */
    public function handoffKey(int $companyId, CarbonInterface $month): string
    {
        return $month->format('Y-m').'#'.$this->history($companyId, $month)->firstWhere('action', 'lock')?->id;
    }

    /** Newest first. @return Collection<int, AttendanceClosing> */
    public function history(int $companyId, CarbonInterface $month): Collection
    {
        return AttendanceClosing::withoutGlobalScopes()->with('creator')->where('company_id', $companyId)->whereDate('month', $month->copy()->startOfMonth())->latest('id')->get();
    }

    /**
     * Days payroll has to know about: approved payroll adjustments, and approved unpaid leave.
     *
     * @return Collection<int, array{employee: Employee, days: float, type: string, reference: string}>
     */
    public function payroll(int $companyId, CarbonInterface $month): Collection
    {
        [$from, $to] = [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()];
        $penalties = AttendanceViolation::withoutGlobalScopes()->with('employee')->where('company_id', $companyId)->whereDate('month', $from)->where('status', 'approved')->where('action', 'payroll')->get()
            ->map(fn (AttendanceViolation $v) => ['employee' => $v->employee, 'days' => $v->days, 'type' => AttendanceViolation::RULES[$v->rule], 'reference' => $v->reference()]);
        $unpaid = LeaveRequest::withoutGlobalScopes()->with('employee')->where('company_id', $companyId)->whereIn('status', ['approved', 'cancel_pending'])
            ->whereHas('type', fn ($q) => $q->where('payment', 'unpaid'))->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get()
            ->map(fn (LeaveRequest $r) => ['employee' => $r->employee, 'days' => $r->daysWithin($from, $to), 'type' => 'Unpaid leave', 'reference' => 'LR-'.$r->id]);

        return $penalties->toBase()->concat($unpaid)->filter(fn ($row) => $row['days'] > 0)->sortBy(fn ($row) => $row['employee']->display_name.$row['reference'])->values();
    }

    private function record(int $companyId, CarbonInterface $month, string $action, string $note, User $by): void
    {
        AttendanceClosing::withoutGlobalScopes()->create(['company_id' => $companyId, 'month' => $month->copy()->startOfMonth()->toDateString(), 'action' => $action, 'note' => $note, 'created_by' => $by->id]);
        AuditLog::record('Attendance month '.['lock' => 'closed', 'reopen' => 'reopened', 'export' => 'exported for payroll'][$action], 'Attendance', $month->format('F Y'), ['note' => $note]);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['note' => $why]);
    }
}
