<?php

namespace App\Services\Attendance;

use App\Models\AttendanceAssignmentRule;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\WorkSchedule;
use App\Services\Leave\DayCounter;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Works out each day from the punches, approved corrections, leave, holidays and the shift. It only ever writes
 * attendance_days, so a day can be worked out again at any time, until its month is closed (Periods).
 *
 * People without an attendance policy are not tracked: their punched days are kept, but nobody marks them absent.
 */
class DayBuilder
{
    public function __construct(private PolicyResolver $policies, private DayCounter $counter, private Periods $periods) {}

    /** Work the days out again, for example after a correction or leave was approved. @param Collection<int, Employee> $employees */
    public function rebuild(Collection $employees, string $from, string $to): void
    {
        $this->fill($employees, $from, $to, true);
    }

    /** After a policy or an assignment changed: fill in what its effective date reaches back to, at most a month. */
    public function catchUp(int $companyId): void
    {
        $this->fill(Employee::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('archived_at')->get(), now()->subDays(31)->toDateString(), now()->toDateString());
    }

    /**
     * Fill in the days that are missing or still open. Days already closed are left alone unless $again.
     *
     * @param  Collection<int, Employee>  $employees
     */
    public function fill(Collection $employees, string $from, string $to, bool $again = false): void
    {
        // Nobody is further ahead than UTC+14.
        $to = min($to, now()->addHours(14)->toDateString());
        foreach ($employees->groupBy('company_id') as $companyId => $people) {
            foreach ($people->chunk(200) as $some) {
                $this->fillCompany((int) $companyId, $some, $from, $to, $again);
            }
        }
    }

    private function fillCompany(int $companyId, Collection $people, string $from, string $to, bool $again): void
    {
        if ($from > $to) {
            return;
        }
        $between = fn (string $model) => $model::withoutGlobalScopes()->whereIn('employee_id', $people->pluck('id'))->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->when($model === AttendanceEvent::class, fn ($q) => $q->orderBy('at'))->orderBy('id')->get()
            ->groupBy(fn ($row) => $row->employee_id.'|'.$row->work_date->toDateString());
        $existing = $between(AttendanceDay::class);
        $events = $between(AttendanceEvent::class);
        $corrections = $between(AttendanceCorrection::class);
        $leaves = LeaveRequest::withoutGlobalScopes()->whereIn('employee_id', $people->pluck('id'))->whereIn('status', ['approved', 'cancel_pending'])
            ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get()->groupBy('employee_id');
        $holidays = Holiday::withoutGlobalScopes()->where('company_id', $companyId)->where('is_published', true)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get();
        $schedules = WorkSchedule::withoutGlobalScopes()->where('company_id', $companyId)->orderBy('id')->get();
        $rules = $this->policies->rules($companyId);
        $closed = $this->periods->closed($companyId);

        $rows = [];
        $gone = [];
        foreach ($people as $employee) {
            $usual = $this->counter->countrySchedule($employee, $schedules);
            foreach (CarbonPeriod::create($from, $to) as $day) {
                $date = $day->toDateString();
                if (in_array(substr($date, 0, 7), $closed, true)) {
                    continue;
                }
                $key = $employee->id.'|'.$date;
                $rule = $this->policies->ruleFor($employee, $day, $rules);
                $schedule = $rule?->schedule ?? $usual;
                $today = now($schedule->timezone)->toDateString();
                /** @var ?AttendanceDay $was */
                $was = $existing->get($key)?->first();
                if ($date > $today || (! $again && $was && $was->status !== 'working' && $date < $today)) {
                    continue;
                }
                $row = $this->work($employee, $date, $date < $today, $schedule, $rule, $was,
                    $events->get($key, collect()),
                    $corrections->get($key, collect())->where('status', 'approved')->last(),
                    $leaves->get($employee->id, collect())->first(fn ($l) => in_array($date, $l->charged_dates, true)),
                    $holidays->contains(fn ($h) => $h->date->toDateString() === $date && in_array($h->country, [null, $employee->work_country], true) && in_array($h->city, [null, $employee->office_city], true)));
                if ($row) {
                    $rows[] = $row;
                } elseif ($was) {
                    $gone[] = $was->id;
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            AttendanceDay::withoutGlobalScopes()->upsert($chunk, ['employee_id', 'work_date']);
        }
        AttendanceDay::withoutGlobalScopes()->whereIn('id', $gone)->delete();
    }

    /** @return array<string, mixed>|null the row of one day, or null when there is nothing to record */
    private function work(Employee $employee, string $date, bool $past, WorkSchedule $schedule, ?AttendanceAssignmentRule $rule, ?AttendanceDay $was, Collection $events, ?AttendanceCorrection $correction, ?LeaveRequest $leave, bool $holiday): ?array
    {
        $policy = $rule?->policy;
        // A closed day keeps the rules it was counted under, whatever changed since.
        $terms = $past && $was && $was->status !== 'working' ? $was->rules : [
            'shift' => $schedule->name, 'start' => $schedule->start_time, 'end' => $schedule->end_time, 'break' => $schedule->break_minutes,
            'policy' => $policy?->name, 'late_grace' => $policy?->late_grace_minutes ?? $schedule->grace_minutes, 'early_grace' => $policy?->early_grace_minutes ?? $schedule->grace_minutes,
            'required' => $policy?->required_minutes, 'half_day' => $policy?->half_day_minutes,
        ];
        $dayOff = ! in_array(Carbon::parse($date)->dayOfWeekIso, $schedule->days);
        $row = [
            'company_id' => $employee->company_id, 'employee_id' => $employee->id, 'work_date' => $date, 'check_in' => null, 'check_out' => null, 'break_minutes' => 0, 'net_minutes' => null,
            'late_minutes' => 0, 'early_minutes' => 0, 'mode' => null, 'source' => null, 'note' => null, 'timezone' => $schedule->timezone, 'rules' => json_encode($terms),
            'attendance_policy_id' => $was?->attendance_policy_id ?? $policy?->id, 'attendance_correction_id' => $correction?->id,
        ];

        if ($events->isEmpty() && ! $correction) {
            $employed = $employee->archived_at === null && (! $employee->join_date || $employee->join_date->toDateString() <= $date);
            $status = match (true) {
                ! $rule || ! $employed => null,
                $leave && ! $leave->half_day => 'on_leave',
                $holiday => 'holiday',
                $dayOff => 'weekly_off',
                $past => 'absent',
                default => null,
            };

            return $status ? ['status' => $status, 'note' => $leave?->half_day ? 'Half-day leave' : null] + $row : null;
        }

        [$in, $out, $break] = $this->times($events);
        if (! $past && ! $events->contains('kind', 'out')) {
            $out = null; // a scan today may be the way to lunch
        }
        if (! $correction && $out && $events->contains('kind', 'scan') && ! $events->contains('kind', 'break')) {
            // A terminal does not say who went to lunch, so the break of the shift is taken off.
            $break = $in->diffInMinutes($out) > $terms['break'] ? $terms['break'] : 0;
        }
        if ($correction) {
            [$in, $out] = [$correction->proposed_in, $correction->proposed_out];
            $span = $in->diffInMinutes($out);
            $break = $break ?: ($span > $terms['break'] ? $terms['break'] : 0);
        }
        $row = ['check_in' => $in, 'check_out' => $out, 'break_minutes' => $break,
            'mode' => $correction?->type === 'wfh' ? 'remote' : ($events->last()?->mode ?? 'office'), 'source' => $correction ? 'correction' : $events->last()->source] + $row;

        // The shift is not expected of someone on leave, or on a day off.
        $expected = ! $leave && ! $holiday && ! $dayOff;
        if ($expected) {
            $late = (int) Carbon::parse($date.' '.$terms['start'], $schedule->timezone)->diffInMinutes($in->copy()->startOfMinute());
            $row['late_minutes'] = $late > $terms['late_grace'] ? $late : 0;
            if ($out) {
                $early = (int) $out->copy()->startOfMinute()->diffInMinutes(Carbon::parse($date.' '.$terms['end'], $schedule->timezone));
                $row['early_minutes'] = $early > $terms['early_grace'] ? $early : 0;
            }
        }
        if ($out) {
            $row['net_minutes'] = max(0, (int) $in->copy()->startOfMinute()->diffInMinutes($out->copy()->startOfMinute()) - $break);
        }
        $short = $expected && $out && $terms['required'] && $row['net_minutes'] < $terms['required'];
        $row['note'] = match (true) {
            $leave !== null => $leave->half_day ? 'Half-day leave' : 'Worked while on approved leave',
            $holiday => 'Worked on a holiday',
            $dayOff => 'Worked on a weekly off',
            $short && $row['net_minutes'] < $terms['half_day'] => 'Less than half a day',
            default => null,
        };

        return ['status' => match (true) {
            ! $out => $past ? 'missing_checkout' : 'working',
            $correction !== null => 'regularized',
            $row['late_minutes'] > 0 => 'late',
            $row['early_minutes'] > 0 => 'early_exit',
            $short => 'insufficient',
            default => 'present',
        }] + $row;
    }

    /**
     * First check-in, last check-out and the minutes on break. A terminal scan counts as either, except within
     * five minutes of the arrival, when somebody scanned twice.
     *
     * @param  Collection<int, AttendanceEvent>  $events
     * @return array{0: ?Carbon, 1: ?Carbon, 2: int}
     */
    public function times(Collection $events): array
    {
        $seconds = 0;
        $paused = null;
        foreach ($events as $event) {
            if ($event->kind === 'break') {
                $paused = $event->at;
            } elseif ($paused && $event->kind !== 'scan') {
                $seconds += $paused->diffInSeconds($event->at);
                $paused = null;
            }
        }

        $in = $events->first(fn ($e) => in_array($e->kind, ['in', 'scan'], true))?->at ?? $events->first()?->at;
        $out = $events->last(fn ($e) => $e->kind === 'out' || ($e->kind === 'scan' && $e->at->gt($in->copy()->addMinutes(5))))?->at;

        return [$in, $out, (int) round($seconds / 60)];
    }
}
