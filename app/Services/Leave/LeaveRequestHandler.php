<?php

namespace App\Services\Leave;

use App\Models\LeaveRequest;
use App\Models\User;

class LeaveRequestHandler
{
    public function decide(int $id, bool $approve, string $note, ?User $by, bool $override = false): void
    {
        app(LeaveRequests::class)->decide($id, $approve, $note, $by, $override);
    }

    /** @return array<int, array<string, string>> */
    public function cards(array $ids): array
    {
        return LeaveRequest::withoutGlobalScopes()->with('employee', 'type')->whereIn('id', $ids)->get()->mapWithKeys(function (LeaveRequest $r) {
            $balance = app(Ledger::class)->balance($r->employee_id, $r->leave_type_id, $r->start_date->year);
            $away = LeaveRequest::withoutGlobalScopes()->with('employee')->whereIn('status', ['approved', 'pending'])
                ->where('company_id', $r->company_id)->where('employee_id', '!=', $r->employee_id)
                ->whereDate('start_date', '<=', $r->end_date)->whereDate('end_date', '>=', $r->start_date)->get()
                ->filter(fn ($o) => $o->employee->department_id === $r->employee->department_id)->map(fn ($o) => $o->employee->display_name)->unique();

            return [$r->id => [
                'Request' => ($r->status === 'cancel_pending' ? 'Cancel approved ' : '').$r->type->name,
                'Dates' => $r->start_date->format('d M Y').' to '.$r->end_date->format('d M Y').' · '.$r->days.' day(s)',
                'Reason' => $r->reason,
                // A type without a yearly quota, such as unpaid leave, has no balance to run out of.
                'Balance' => (app(PlanResolver::class)->planFor($r->employee)?->rules()->where('leave_type_id', $r->leave_type_id)->value('annual_days') === null ? 'No limit' : $balance['available'].' available').', '.$balance['used'].' used',
                'Also away' => $away->implode(', ') ?: 'Nobody in the department',
            ]];
        })->all();
    }
}
