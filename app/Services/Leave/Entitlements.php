<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\LeaveRequest;

/** Posts what each employee is entitled to under their plan. Safe to run any number of times. */
class Entitlements
{
    public function __construct(private PlanResolver $plans, private Ledger $ledger) {}

    /** @return int rows written */
    public function run(?int $companyId = null, ?Employee $only = null): int
    {
        $posted = 0;
        $year = today()->year;
        $employees = $only ? collect([$only]) : Employee::withoutGlobalScopes()->whereNull('archived_at')->when($companyId, fn ($q) => $q->where('company_id', $companyId))->get();
        foreach ($employees as $employee) {
            $plan = $this->plans->planFor($employee);
            if (! $plan || ($employee->join_date && $employee->join_date->gt(today()->endOfYear()))) {
                continue;
            }
            // First month of this year the person is employed.
            $first = $employee->join_date && $employee->join_date->year === $year ? $employee->join_date->month : 1;
            foreach ($plan->rules()->get() as $rule) {
                if ($rule->annual_days === null) {
                    continue;
                }
                $key = "{$employee->id}:{$rule->leave_type_id}:$year";
                if ($rule->accrual === 'monthly') {
                    for ($month = $first; $month <= today()->month; $month++) {
                        // Cumulative rounding, so twelve months add up to exactly the annual days.
                        $days = round($rule->annual_days * $month / 12, 1) - round($rule->annual_days * ($month - 1) / 12, 1);
                        $posted += (int) $this->ledger->post($employee, $rule->leave_type_id, $year, 'accrual', $days, ['unique_key' => "accrual:$key:$month"]);
                    }
                } else {
                    $days = $rule->prorate ? round($rule->annual_days * (13 - $first) / 12 * 2) / 2 : $rule->annual_days;
                    $posted += (int) $this->ledger->post($employee, $rule->leave_type_id, $year, 'grant', $days, ['unique_key' => "grant:$key"]);
                }
                if ($rule->carry_limit > 0) {
                    $left = min($rule->carry_limit, $this->ledger->balance($employee->id, $rule->leave_type_id, $year - 1)['available']);
                    if ($left > 0) {
                        $posted += (int) $this->ledger->post($employee, $rule->leave_type_id, $year, 'carry', $left, ['unique_key' => "carry:$key"]);
                    }
                }
            }
        }

        return $posted;
    }

    /** Mark people on approved leave today as "On Leave", and back to active when it ends. */
    public function syncStatuses(?Employee $only = null): void
    {
        $away = LeaveRequest::withoutGlobalScopes()->whereIn('status', ['approved', 'cancel_pending'])->where('half_day', false)
            ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->pluck('employee_id');
        $scope = fn () => Employee::withoutGlobalScopes()->when($only, fn ($q) => $q->whereKey($only->id));
        $scope()->whereIn('id', $away)->where('status', 'active')->update(['status' => 'on_leave']);
        $scope()->whereNotIn('id', $away)->where('status', 'on_leave')->update(['status' => 'active']);
    }
}
