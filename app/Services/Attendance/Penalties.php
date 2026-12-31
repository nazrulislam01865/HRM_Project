<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDay;
use App\Models\AttendancePolicy;
use App\Models\AttendanceViolation;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\Leave\Ledger;
use App\Services\Leave\Notify;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * LA-22: compares a month with the rules of each person's attendance policy and proposes penalties. HR decides every one.
 *
 * A proposal holds the days it is about. Once decided, those days are never counted again, so running the rules
 * twice proposes nothing new, and days that come later in the month can still add up to another proposal.
 */
class Penalties
{
    public function __construct(private DayBuilder $days, private Periods $periods, private Ledger $ledger) {}

    /** How often the late rule is met by this many late days. */
    public static function times(AttendancePolicy $policy, int $lateDays): int
    {
        if ($policy->late_action === 'none' || ! $policy->late_threshold) {
            return 0;
        }

        return $policy->late_trigger === 'once' ? (int) ($lateDays >= $policy->late_threshold) : intdiv($lateDays, $policy->late_threshold);
    }

    /** Bring the waiting proposals of a month up to date. @return int how many are waiting */
    public function evaluate(int $companyId, CarbonInterface $month, ?Employee $only = null): int
    {
        return DB::transaction(function () use ($companyId, $month, $only) {
            [$from, $to] = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
            $this->periods->guard($companyId, $from, field: 'month');
            // Two runs at once would both propose.
            DB::select('select pg_advisory_xact_lock(?, ?)', [7100, $companyId]);
            $people = $only ? collect([$only]) : Employee::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('archived_at')->get();
            $this->days->fill($people, $from->toDateString(), $to->toDateString());

            $inMonth = fn (string $model) => $model::withoutGlobalScopes()->where('company_id', $companyId)->when($only, fn ($q) => $q->where('employee_id', $only->id));
            $days = $inMonth(AttendanceDay::class)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->whereNotNull('attendance_policy_id')
                ->orderBy('work_date')->get(['employee_id', 'work_date', 'status', 'late_minutes', 'attendance_policy_id'])->groupBy('employee_id');
            $before = $inMonth(AttendanceViolation::class)->whereDate('month', $from)->get()->groupBy('employee_id');
            $policies = AttendancePolicy::withoutGlobalScopes()->where('company_id', $companyId)->get()->keyBy('id');

            $keep = [];
            foreach ($days as $employeeId => $theirs) {
                // The policy they were last counted under in this month.
                $policy = $policies[$theirs->last()->attendance_policy_id];
                $decided = $before->get($employeeId, collect())->where('status', '!=', 'pending');
                foreach (['late' => $theirs->where('late_minutes', '>', 0), 'absent' => $theirs->where('status', 'absent')] as $rule => $found) {
                    $done = $decided->where('rule', $rule);
                    $dates = $found->map(fn ($d) => $d->work_date->toDateString())->diff($done->flatMap->dates)->values();
                    $proposal = $rule === 'late' ? $this->late($policy, $dates->all(), $done->isNotEmpty()) : $this->absent($policy, $dates->all());
                    if ($proposal) {
                        $keep[] = AttendanceViolation::withoutGlobalScopes()->updateOrCreate(
                            ['company_id' => $companyId, 'employee_id' => $employeeId, 'month' => $from->toDateString(), 'rule' => $rule, 'status' => 'pending'],
                            $proposal + ['terms' => ['policy' => $policy->name, 'threshold' => $policy->late_threshold, 'trigger' => $policy->late_trigger]])->id;
                    }
                }
            }
            // Corrected or approved as leave since: nothing left to propose.
            $inMonth(AttendanceViolation::class)->whereDate('month', $from)->where('status', 'pending')->whereNotIn('id', $keep)->delete();

            return count($keep);
        });
    }

    /** @param array<int, string> $dates @return array<string, mixed>|null */
    private function late(AttendancePolicy $policy, array $dates, bool $already): ?array
    {
        $times = self::times($policy, count($dates));
        if (! $times || ($policy->late_trigger === 'once' && $already)) {
            return null;
        }

        return ['dates' => $policy->late_trigger === 'once' ? $dates : array_slice($dates, 0, $times * $policy->late_threshold), 'action' => $policy->late_action,
            'days' => $policy->late_action === 'warning' ? 0 : $times * (float) $policy->late_days, 'leave_type_id' => $policy->late_action === 'leave' ? $policy->late_leave_type_id : null];
    }

    /** @param array<int, string> $dates @return array<string, mixed>|null */
    private function absent(AttendancePolicy $policy, array $dates): ?array
    {
        return $dates && $policy->absence_action !== 'none'
            ? ['dates' => $dates, 'action' => $policy->absence_action, 'days' => $policy->absence_action === 'payroll' ? count($dates) : 0, 'leave_type_id' => null] : null;
    }

    /** Refuse, before anyone is asked to approve it, what could not be posted anyway. */
    public function ensurePostable(AttendanceViolation $v, array $as): void
    {
        abort_unless($v->status === 'pending', 409, 'This was already decided.');
        $this->periods->guard($v->company_id, $v->month, field: 'note');
        if ($as['action'] === 'warning') {
            return;
        }
        if ($as['days'] > $v->days || $as['days'] <= 0) {
            $this->refuse('Post more than zero and at most the proposed days.');
        }
        $left = $as['action'] === 'leave' ? $this->ledger->balance($v->employee_id, (int) $as['leave_type_id'], $v->month->year)['available'] : null;
        if ($left !== null && $as['days'] > $left) {
            $this->refuse("Only $left day(s) of this leave are available. Post fewer days or choose a payroll adjustment.");
        }
    }

    /**
     * HR may make a proposal milder (fewer days, another action), never harsher.
     *
     * @param  array{action: string, days: float, leave_type_id: ?int}  $as  what to post
     */
    public function decide(int $id, bool $approve, string $note, User $by, array $as): void
    {
        $seen = AttendanceViolation::withoutGlobalScopes()->findOrFail($id);
        abort_if($seen->employee->user_id === $by->id, 403, 'Nobody decides their own penalty.');
        abort_unless($seen->status === 'pending', 409, 'This was already decided.');
        // A correction or leave approved since may have changed it.
        $this->evaluate($seen->company_id, $seen->month, $seen->employee);
        $now = AttendanceViolation::withoutGlobalScopes()->find($id);
        if (! $now || $now->dates !== $seen->dates || $now->days !== $seen->days || $now->action !== $seen->action) {
            $this->refuse('The attendance changed since this was proposed. The list is up to date now, please look again.');
        }

        DB::transaction(function () use ($id, $approve, $note, $by, $as) {
            $v = $this->locked($id, 'pending');
            if ($approve) {
                $days = $as['action'] === 'warning' ? 0.0 : (float) $as['days'];
                if ($days > $v->days || ($as['action'] !== 'warning' && $days <= 0)) {
                    $this->refuse('Post more than zero and at most the proposed days.');
                }
                $v->fill(['action' => $as['action'], 'days' => $days, 'leave_type_id' => $as['action'] === 'leave' ? $as['leave_type_id'] : null]);
                if ($v->action === 'leave') {
                    Employee::withoutGlobalScopes()->whereKey($v->employee_id)->lockForUpdate()->first();
                    $left = $this->ledger->balance($v->employee_id, (int) $v->leave_type_id, $v->month->year)['available'];
                    if ($days > $left) {
                        $this->refuse("Only $left day(s) of this leave are available. Post fewer days or choose a payroll adjustment.");
                    }
                    $this->post($v, -$days, "violation:{$v->id}");
                }
            }
            $v->fill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->log($approve ? 'approved' : 'rejected', $v, $note);
            if ($approve) {
                $what = AttendanceViolation::ACTIONS[$v->action].($v->days ? ': '.$v->days.' day(s)' : '');
                Notify::employee($v->employee, 'Attendance penalty for '.$v->month->format('F Y'), $what.'. '.$note, route('attendance.history', ['month' => $v->month->format('Y-m')]));
            }
        });
    }

    /** Take a posted penalty back: the leave days return, and it leaves the payroll file. */
    public function reverse(int $id, string $note, User $by): void
    {
        DB::transaction(function () use ($id, $note, $by) {
            $v = $this->locked($id, 'approved');
            abort_if($v->employee->user_id === $by->id, 403, 'Nobody decides their own penalty.');
            if ($v->action === 'leave') {
                $this->post($v, $v->days, "violation-back:{$v->id}");
            }
            $v->update(['status' => 'reversed', 'reversal_note' => $note]);
            $this->log('reversed', $v, $note);
            Notify::employee($v->employee, 'Attendance penalty taken back', $v->month->format('F Y').'. '.$note, route('attendance.history', ['month' => $v->month->format('Y-m')]));
        });
    }

    private function locked(int $id, string $status): AttendanceViolation
    {
        $v = AttendanceViolation::withoutGlobalScopes()->findOrFail($id);
        $this->periods->guard($v->company_id, $v->month, field: 'note');
        $v = AttendanceViolation::withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
        abort_unless($v->status === $status, 409, 'This was already decided.');

        return $v;
    }

    private function post(AttendanceViolation $v, float $days, string $key): void
    {
        $this->ledger->post($v->employee, (int) $v->leave_type_id, $v->month->year, 'adjust', $days, ['unique_key' => $key, 'note' => $v->reference().' '.AttendanceViolation::RULES[$v->rule].', '.$v->month->format('F Y')]);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['note' => $why]);
    }

    private function log(string $what, AttendanceViolation $v, string $note): void
    {
        AuditLog::record('Attendance penalty '.$what, 'Attendance', $v->employee->employee_code.' '.$v->employee->display_name,
            ['reference' => $v->reference(), 'month' => $v->month->format('Y-m'), 'action' => $v->action, 'days' => $v->days, 'reason' => $note]);
    }
}
