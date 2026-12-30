<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveType;
use Illuminate\Support\Collection;

/** The leave balances of many people in one table. */
class BalanceSheet
{
    public const HEADINGS = ['ID', 'Name', 'Department', 'Plan', 'Leave type', 'Year', 'Allocated', 'Used', 'Pending', 'Available'];

    public function __construct(private PlanResolver $plans, private Ledger $ledger) {}

    /** @param Collection<int, Employee> $people with their department @return Collection<int, array<int, mixed>> */
    public function rows(Collection $people, int $year): Collection
    {
        return $people->toBase()->flatMap(function (Employee $employee) use ($year) {
            $plan = $this->plans->planFor($employee);
            $types = LeaveType::whereIn('id', LeaveLedgerEntry::where('employee_id', $employee->id)->where('year', $year)->pluck('leave_type_id')
                ->merge($plan?->rules()->pluck('leave_type_id') ?? []))->orderBy('name')->get();

            return $types->toBase()->map(function (LeaveType $type) use ($employee, $plan, $year) {
                $b = $this->ledger->balance($employee->id, $type->id, $year);

                return [$employee->employee_code, $employee->display_name, $employee->department?->name, $plan?->name, $type->name, $year, $b['allocated'], $b['used'], $b['pending'], $b['available']];
            });
        });
    }
}
