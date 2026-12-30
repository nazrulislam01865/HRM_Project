<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\WfhRequest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Work from home: once approved, the employee can check in from home on those days. */
class WfhRequests extends RequestFlow
{
    protected function workflow(): string
    {
        return 'wfh_requests';
    }

    protected function name(): string
    {
        return 'Work from home';
    }

    protected function dates(Model $request): string
    {
        return $request->start_date->format('d M Y').($request->start_date->isSameDay($request->end_date) ? '' : ' to '.$request->end_date->format('d M Y'));
    }

    protected function ownUrl(): string
    {
        return route('attendance.wfh');
    }

    protected function teamUrl(): string
    {
        return route('attendance.wfh-requests');
    }

    /** @param array{from: string, to: string, reason: string} $data */
    public function submit(Employee $employee, array $data): WfhRequest
    {
        return $this->send($employee, function () use ($employee, $data) {
            [$from, $to] = [Carbon::parse($data['from']), Carbon::parse($data['to'])];
            if ($data['from'] < now($this->counter->scheduleFor($employee)->timezone)->toDateString()) {
                $this->refuse('Past dates are not allowed. Ask for a correction instead.');
            }
            if ($from->diffInDays($to) > 92) {
                $this->refuse('Ask for at most three months at a time.');
            }
            $dates = $this->counter->charged($employee, $from, $to);
            if (! $dates) {
                $this->refuse('These dates are all weekends or holidays.');
            }
            $overlaps = fn ($query) => $query->where('employee_id', $employee->id)->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from);
            if ($overlaps(WfhRequest::withoutGlobalScopes()->whereIn('status', ['pending', 'approved']))->exists()) {
                $this->refuse('You already have a request for some of these dates.');
            }
            if ($overlaps(LeaveRequest::withoutGlobalScopes()->whereIn('status', LeaveRequest::ACTIVE)->where('half_day', false))->exists()) {
                $this->refuse('You asked for leave on some of these dates.');
            }

            return ['start_date' => $data['from'], 'end_date' => $data['to'], 'days' => count($dates), 'reason' => $data['reason']];
        });
    }

    /** Coming to the office after all needs nobody's approval. */
    public function cancel(WfhRequest $request): void
    {
        DB::transaction(function () use ($request) {
            $request = $this->locked($request->id);
            abort_unless($request->status === 'approved' && $request->start_date->toDateString() > now($this->counter->scheduleFor($request->employee)->timezone)->toDateString(), 409, 'Only an approved request that has not started can be cancelled.');
            $request->update(['status' => 'cancelled']);
            $this->log('cancelled', $request);
        });
    }

    protected function card(Model $request): array
    {
        $also = WfhRequest::withoutGlobalScopes()->with('employee')->where('company_id', $request->company_id)->where('employee_id', '!=', $request->employee_id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $request->end_date)->whereDate('end_date', '>=', $request->start_date)->get()
            ->filter(fn ($o) => $o->employee->department_id === $request->employee->department_id)->map(fn ($o) => $o->employee->display_name)->unique();

        return ['Request' => 'Work from home', 'Dates' => $this->dates($request).' · '.$request->days.' day(s)', 'Reason' => $request->reason, 'Also at home' => $also->implode(', ') ?: 'Nobody in the department'];
    }
}
