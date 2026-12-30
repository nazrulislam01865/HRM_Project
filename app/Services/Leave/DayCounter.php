<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WorkSchedule;
use App\Services\Attendance\PolicyResolver;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/** Which days of a range are charged: working days of the employee's schedule, less published holidays. */
class DayCounter
{
    public function __construct(private PolicyResolver $policies) {}

    /** The shift of an attendance assignment rule, else the schedule of their country, else the default one. */
    public function scheduleFor(Employee $employee, ?CarbonInterface $on = null): WorkSchedule
    {
        return $this->policies->ruleFor($employee, $on)?->schedule ?? $this->countrySchedule($employee);
    }

    public function countrySchedule(Employee $employee, ?Collection $schedules = null): WorkSchedule
    {
        $schedules ??= WorkSchedule::withoutGlobalScopes()->where('company_id', $employee->company_id)->orderBy('id')->get();

        return $schedules->firstWhere('country', $employee->work_country)
            ?? $schedules->firstWhere('is_default', true)
            ?? new WorkSchedule(['name' => 'Standard', 'days' => [1, 2, 3, 4, 5], 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'grace_minutes' => 10, 'timezone' => 'Asia/Dhaka']);
    }

    /** @return array<string, string> date => holiday name, for the employee's country and city */
    public function holidays(Employee $employee, CarbonInterface $from, CarbonInterface $to): array
    {
        return Holiday::withoutGlobalScopes()->where('company_id', $employee->company_id)->where('is_published', true)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->where(fn ($q) => $q->whereNull('country')->orWhere('country', $employee->work_country))
            ->where(fn ($q) => $q->whereNull('city')->orWhere('city', $employee->office_city))
            ->get()->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name])->all();
    }

    /** @return array<int, string> the charged dates */
    public function charged(Employee $employee, CarbonInterface $from, CarbonInterface $to, bool $countOffDays = false): array
    {
        $days = $this->scheduleFor($employee, $from)->days;
        $holidays = $this->holidays($employee, $from, $to);
        $out = [];
        foreach (CarbonPeriod::create($from, $to) as $date) {
            if ($countOffDays || (in_array($date->dayOfWeekIso, $days) && ! isset($holidays[$date->toDateString()]))) {
                $out[] = $date->toDateString();
            }
        }

        return $out;
    }
}
