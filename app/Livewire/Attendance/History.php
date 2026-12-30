<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendanceViolation;
use App\Models\Employee;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\Periods;
use App\Services\Attendance\Punches;
use App\Services\Leave\DayCounter;
use App\Support\RequiresPermission;
use Carbon\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;

/** LA-18 and LA-19: the employee's own days, and asking to put one right. */
class History extends Component
{
    #[Url]
    public string $month = '';

    public string $status = '';

    public ?int $detailId = null;

    public bool $correcting = false;

    public string $date = '';

    public string $type = '';

    public string $in = '';

    public string $out = '';

    public string $reason = '';

    private function me(): ?Employee
    {
        return Employee::where('user_id', auth()->id())->first();
    }

    #[RequiresPermission('my_attendance.create')]
    public function correct(?string $date = null): void
    {
        $this->reset('type', 'in', 'out', 'reason', 'detailId');
        $this->resetErrorBag();
        $this->date = $date && Carbon::canBeCreatedFromFormat($date, 'Y-m-d') ? $date : '';
        $this->prefill();
        $this->correcting = true;
    }

    public function updatedDate(): void
    {
        $this->prefill();
    }

    /** Start from what was recorded, so only the wrong part has to be typed. */
    private function prefill(): void
    {
        $day = $this->date !== '' ? AttendanceDay::where('employee_id', $this->me()?->id)->whereDate('work_date', $this->date)->first() : null;
        $this->in = $day?->clock('check_in') ?? '';
        $this->out = $day?->clock('check_out') ?? '';
    }

    public function close(): void
    {
        $this->correcting = false;
        $this->detailId = null;
    }

    #[RequiresPermission('my_attendance.create')]
    public function submit(Corrections $corrections): void
    {
        $me = $this->me();
        abort_unless($me !== null, 403);
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'type' => ['required', 'in:'.implode(',', array_keys(AttendanceCorrection::TYPES))],
            'in' => ['required', 'date_format:H:i'],
            'out' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [], ['type' => 'what happened', 'in' => 'check-in time', 'out' => 'check-out time']);
        $corrections->submit($me, ['date' => $this->date, 'type' => $this->type, 'in' => $this->in, 'out' => $this->out, 'reason' => trim($this->reason)]);
        $this->correcting = false;
        session()->flash('status', 'Correction sent for approval.');
    }

    public function withdraw(int $id, Corrections $corrections): void
    {
        $corrections->withdraw(AttendanceCorrection::where('employee_id', $this->me()?->id)->findOrFail($id));
        session()->flash('status', 'Correction withdrawn.');
    }

    public function render()
    {
        $me = $this->me();
        $start = Carbon::canBeCreatedFromFormat($this->month, 'Y-m') ? Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay() : today()->startOfMonth();
        $this->month = $start->format('Y-m');
        $days = $me ? AttendanceDay::where('employee_id', $me->id)->whereDate('work_date', '>=', $start)->whereDate('work_date', '<=', $start->copy()->endOfMonth())->orderByDesc('work_date')->get() : collect();
        $count = fn (array $statuses) => $days->whereIn('status', $statuses)->count();
        $detail = $me && $this->detailId ? AttendanceDay::with('correction')->where('employee_id', $me->id)->find($this->detailId) : null;

        return view('livewire.attendance.history', [
            'me' => $me, 'days' => $this->status === '' ? $days : $days->where('status', $this->status),
            'kpis' => ['Present' => $count(['present', 'late', 'early_exit', 'insufficient', 'regularized', 'missing_checkout', 'working']), 'Late or early exit' => $days->filter(fn ($d) => $d->late_minutes || $d->early_minutes)->count(),
                'Absent' => $count(['absent']), 'Leave or holiday' => $count(['on_leave', 'holiday']), 'Net hours' => round($days->sum('net_minutes') / 60, 1)],
            'detail' => $detail, 'events' => $detail ? app(Punches::class)->events($me, $detail->work_date->toDateString()) : collect(),
            'corrections' => $me ? AttendanceCorrection::where('employee_id', $me->id)->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('work_date')->limit(20)->get() : collect(),
            'penalties' => $me ? AttendanceViolation::with('leaveType')->where('employee_id', $me->id)->whereDate('month', $start)->whereIn('status', ['approved', 'reversed'])->orderBy('id')->get() : collect(),
            'closed' => $me && app(Periods::class)->isClosed($me->company_id, $start),
            'schedule' => $me && $this->correcting ? app(DayCounter::class)->scheduleFor($me) : null,
        ]);
    }
}
