<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WorkSchedule;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

/** Which days of a range are charged: working days of the employee's schedule, less published holidays. */
class DayCounter
{
    public function scheduleFor(Employee $employee): WorkSchedule
    {
        $schedules = WorkSchedule::withoutGlobalScopes()->where('company_id', $employee->company_id)->orderBy('id')->get();

        return $schedules->firstWhere('country', $employee->work_country)
            ?? $schedules->firstWhere('is_default', true)
            ?? new WorkSchedule(['days' => [1, 2, 3, 4, 5], 'timezone' => 'Asia/Dhaka']);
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
        $days = $this->scheduleFor($employee)->days;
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
