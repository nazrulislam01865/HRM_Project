<?php

namespace App\Services\Attendance;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** LA-19 and LA-20: an approved correction sets the times of the day. The punches stay as they were. */
class Corrections extends RequestFlow
{
    protected function workflow(): string
    {
        return 'attendance_corrections';
    }

    protected function name(): string
    {
        return 'Attendance correction';
    }

    protected function dates(Model $request): string
    {
        return $request->work_date->format('d M Y');
    }

    protected function ownUrl(): string
    {
        return route('attendance.history');
    }

    protected function teamUrl(): string
    {
        return route('attendance.corrections');
    }

    /** @param array{date: string, type: string, in: string, out: string, reason: string} $data times on the employee's own clock */
    public function submit(Employee $employee, array $data): AttendanceCorrection
    {
        $zone = $this->counter->scheduleFor($employee, Carbon::parse($data['date']))->timezone;
        [$in, $out] = [Carbon::parse($data['date'].' '.$data['in'], $zone)->utc(), Carbon::parse($data['date'].' '.$data['out'], $zone)->utc()];

        return $this->send($employee, function () use ($employee, $data, $in, $out) {
            if ($out->lte($in)) {
                $this->refuse('The check-out must be after the check-in.');
            }
            if ($out->gt(now())) {
                $this->refuse('A correction can only be about time that has passed.');
            }
            $this->periods->guard($employee->company_id, Carbon::parse($data['date']));
            if ($employee->join_date && $data['date'] < $employee->join_date->toDateString()) {
                $this->refuse('This day is before your first working day.');
            }
            if (AttendanceCorrection::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('work_date', $data['date'])->where('status', 'pending')->exists()) {
                $this->refuse('A correction for this day is already waiting.');
            }
            $this->days->fill(collect([$employee]), $data['date'], $data['date']);
            $day = AttendanceDay::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('work_date', $data['date'])->first();

            return ['work_date' => $data['date'], 'type' => $data['type'], 'proposed_in' => $in, 'proposed_out' => $out, 'reason' => $data['reason'],
                'original' => ['in' => $day?->clock('check_in') ?: null, 'out' => $day?->clock('check_out') ?: null, 'status' => $day?->status, 'zone' => $this->counter->scheduleFor($employee, Carbon::parse($data['date']))->timezone]];
        });
    }

    protected function ensureOpen(Model $request): void
    {
        $this->periods->guard($request->company_id, $request->work_date);
    }

    protected function apply(Model $request): void
    {
        $this->days->rebuild(collect([$request->employee]), $request->work_date->toDateString(), $request->work_date->toDateString());
    }

    /** "09:21 to 18:02", with a word where a punch is missing. */
    public static function original(AttendanceCorrection $c): string
    {
        $was = $c->original ?? [];
        $times = ($was['in'] ?? null) || ($was['out'] ?? null) ? ($was['in'] ?? 'no check-in').' to '.($was['out'] ?? 'no check-out') : 'No punches';

        return $times.(isset($was['status']) ? ' · '.(AttendanceDay::STATUSES[$was['status']] ?? $was['status']) : '');
    }

    public static function proposed(AttendanceCorrection $c): string
    {
        $zone = $c->original['zone'] ?? 'UTC';

        return $c->proposed_in->copy()->setTimezone($zone)->format('H:i').' to '.$c->proposed_out->copy()->setTimezone($zone)->format('H:i');
    }

    protected function card(Model $request): array
    {
        return ['Request' => AttendanceCorrection::TYPES[$request->type], 'Dates' => $this->dates($request), 'Original' => self::original($request), 'Proposed' => self::proposed($request), 'Reason' => $request->reason];
    }
}
