<?php

namespace App\Livewire\Leave;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Support\Access;
use Carbon\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;

/** LA-11: approved and pending absences of the people in reach, month by month. */
class Calendar extends Component
{
    #[Url]
    public string $month = '';

    public function shift(int $by): void
    {
        $this->month = $this->start()->addMonths($by)->format('Y-m');
    }

    private function start(): Carbon
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) ? Carbon::parse($this->month.'-01') : today()->startOfMonth();
    }

    public function render()
    {
        $start = $this->start();
        $end = $start->copy()->endOfMonth();
        $people = Access::limit(Employee::query(), auth()->user(), 'leave_requests')->pluck('id');
        $requests = LeaveRequest::with('employee', 'type')->whereIn('employee_id', $people)->whereIn('status', LeaveRequest::ACTIVE)
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get();
        $days = [];
        foreach ($requests as $r) {
            foreach ($r->charged_dates as $date) {
                $days[$date][] = $r;
            }
        }

        return view('livewire.leave.calendar', [
            'start' => $start, 'days' => $days,
            'holidays' => Holiday::where('is_published', true)->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->get()->groupBy(fn ($h) => $h->date->toDateString()),
            // A leave type can say something about health, so only HR sees it here.
            'showType' => auth()->user()->can('leave_setup.update'),
        ]);
    }
}
