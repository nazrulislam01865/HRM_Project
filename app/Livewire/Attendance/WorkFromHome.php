<?php

namespace App\Livewire\Attendance;

use App\Models\Employee;
use App\Models\WfhRequest;
use App\Services\Attendance\WfhRequests;
use App\Services\Leave\DayCounter;
use App\Support\RequiresPermission;
use Carbon\Carbon;
use Livewire\Component;

/** The employee's own work from home requests. */
class WorkFromHome extends Component
{
    public bool $asking = false;

    public string $from = '';

    public string $to = '';

    public string $reason = '';

    private function me(): ?Employee
    {
        return Employee::where('user_id', auth()->id())->first();
    }

    #[RequiresPermission('my_attendance.create')]
    public function ask(): void
    {
        $this->reset('from', 'to', 'reason');
        $this->resetErrorBag();
        $this->asking = true;
    }

    public function close(): void
    {
        $this->asking = false;
    }

    public function updatedFrom(): void
    {
        if ($this->to === '' || $this->to < $this->from) {
            $this->to = $this->from;
        }
    }

    #[RequiresPermission('my_attendance.create')]
    public function submit(WfhRequests $requests): void
    {
        $me = $this->me();
        abort_unless($me !== null, 403);
        $this->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [], ['from' => 'start date', 'to' => 'end date']);
        $requests->submit($me, ['from' => $this->from, 'to' => $this->to, 'reason' => trim($this->reason)]);
        $this->asking = false;
        session()->flash('status', 'Request sent for approval.');
    }

    private function own(int $id): WfhRequest
    {
        return WfhRequest::where('employee_id', $this->me()?->id)->findOrFail($id);
    }

    public function withdraw(int $id, WfhRequests $requests): void
    {
        $requests->withdraw($this->own($id));
        session()->flash('status', 'Request withdrawn.');
    }

    public function cancel(int $id, WfhRequests $requests): void
    {
        $requests->cancel($this->own($id));
        session()->flash('status', 'Cancelled. You are expected in the office on those days.');
    }

    public function render()
    {
        $me = $this->me();

        // Days off need no request, so the form says so before anything is sent.
        $daysOff = $me && $this->asking && strtotime($this->from) && strtotime($this->to) && $this->to >= $this->from
            && Carbon::parse($this->from)->diffInDays($this->to) <= 92 && ! app(DayCounter::class)->charged($me, Carbon::parse($this->from), Carbon::parse($this->to));

        return view('livewire.attendance.work-from-home', ['me' => $me, 'daysOff' => $daysOff,
            'requests' => $me ? WfhRequest::where('employee_id', $me->id)->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('start_date')->get() : collect()]);
    }
}
