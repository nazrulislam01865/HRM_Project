<?php

namespace App\Services\Attendance;

use App\Models\AttendanceEvent;
use App\Models\AttendanceLocation;
use App\Models\Employee;
use App\Models\WfhRequest;
use App\Services\Leave\DayCounter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Check in, break, resume and check out, always at the server's time. */
class Punches
{
    /** What can follow the last punch of the day. */
    private const NEXT = ['' => ['in'], 'in' => ['break', 'out'], 'break' => ['resume', 'out'], 'resume' => ['break', 'out'], 'out' => []];

    public function __construct(private DayCounter $counter, private DayBuilder $days, private PolicyResolver $policies) {}

    /** Today's date on the employee's own clock. */
    public function today(Employee $employee): string
    {
        return now($this->counter->scheduleFor($employee)->timezone)->toDateString();
    }

    /** @return Collection<int, AttendanceEvent> */
    public function events(Employee $employee, string $date): Collection
    {
        return AttendanceEvent::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('work_date', $date)->with('device')->orderBy('at')->orderBy('id')->get();
    }

    /** @return array<int, string> */
    public function allowed(Collection $events): array
    {
        // Somebody who scanned at a terminal has arrived.
        $last = $events->where('kind', '!=', 'scan')->last()?->kind;

        return self::NEXT[$last ?? ($events->isEmpty() ? '' : 'in')];
    }

    /** Where they may work from today: home needs an approved request, or a hybrid or remote arrangement. @return array<int, string> */
    public function modes(Employee $employee, string $date): array
    {
        $approved = WfhRequest::withoutGlobalScopes()->where('employee_id', $employee->id)->where('status', 'approved')->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists();

        return match (true) {
            $approved || $employee->work_arrangement === 'Remote' => ['remote', 'office'],
            $employee->work_arrangement === 'Hybrid' => ['office', 'remote'],
            default => ['office'],
        };
    }

    /** The workplace of the assignment rule that applies today; null = check in from anywhere. */
    public function location(Employee $employee): ?AttendanceLocation
    {
        return $this->policies->ruleFor($employee)?->location;
    }

    public function punch(Employee $employee, string $kind, string $mode): AttendanceEvent
    {
        return DB::transaction(function () use ($employee, $kind, $mode) {
            // One punch at a time, so a double click cannot record two.
            Employee::withoutGlobalScopes()->whereKey($employee->id)->lockForUpdate()->first();
            $date = $this->today($employee);
            $events = $this->events($employee, $date);
            $refuse = fn (string $why) => throw ValidationException::withMessages(['punch' => $why]);
            if ($employee->archived_at || ($employee->join_date && $employee->join_date->toDateString() > $date)) {
                $refuse('You can check in from your first working day.');
            }
            if (! in_array($kind, $this->allowed($events), true)) {
                $refuse('This was already recorded. The page now shows where you are.');
            }
            // The place is chosen at check-in and stays for the day.
            $mode = $events->first()?->mode ?? $mode;
            if (! in_array($mode, $this->modes($employee, $date), true) && $events->isEmpty()) {
                $refuse('Ask for work from home first. Your manager has to approve it.');
            }
            if ($mode === 'office' && $why = $this->location($employee)?->refusal(request()->ip())) {
                $refuse($why);
            }
            $event = AttendanceEvent::withoutGlobalScopes()->create(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'work_date' => $date,
                'kind' => $kind, 'at' => now(), 'mode' => $mode, 'ip' => request()->ip(), 'created_by' => auth()->id()]);
            $this->days->rebuild(collect([$employee]), $date, $date);

            return $event;
        });
    }
}
