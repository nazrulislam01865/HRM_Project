<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\LeaveAssignmentRule;
use App\Models\LeaveEnrollment;
use App\Models\LeavePlan;
use Illuminate\Database\Eloquent\Model;

/** The leave plan of an employee: an HR override, else the highest-priority matching assignment rule. */
class PlanResolver
{
    public const CRITERIA = ['employment_type' => 'employment_type', 'department_id' => 'department_id', 'grade_id' => 'grade_id', 'country' => 'work_country', 'employee_id' => 'id'];

    public function planFor(Employee $employee): ?LeavePlan
    {
        $override = LeaveEnrollment::withoutGlobalScopes()->with('plan')->where('employee_id', $employee->id)->first();
        if ($override) {
            return $override->plan;
        }
        $rules = LeaveAssignmentRule::withoutGlobalScopes()->with('plan')->where('company_id', $employee->company_id)
            ->where('is_active', true)->orderByDesc('priority')->orderBy('id')->get();
        $months = $employee->join_date ? (int) max(0, $employee->join_date->diffInMonths(today())) : 0;
        foreach ($rules as $rule) {
            if ($rule->plan?->status !== 'active' || $rule->plan->effective_from->gt(today()) || $months < $rule->min_service_months) {
                continue;
            }
            if (self::matches($rule, $employee)) {
                return $rule->plan;
            }
        }

        return null;
    }

    /** Does this person meet every condition the rule sets? An empty condition matches everyone. */
    public static function matches(Model $rule, Employee $employee): bool
    {
        return collect(self::CRITERIA)->every(fn ($attribute, $column) => $rule->{$column} === null || (string) $rule->{$column} === (string) $employee->{$attribute});
    }

    /**
     * An active rule of the same priority that could match the same person, or null. A tie must not be saved.
     *
     * @param  class-string<Model>  $model
     */
    public function conflict(array $data, int $companyId, ?int $ignoreId = null, string $model = LeaveAssignmentRule::class): ?Model
    {
        return $model::withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)
            ->where('priority', $data['priority'])->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->get()
            ->first(fn ($other) => collect(array_keys(self::CRITERIA))->every(
                fn ($c) => ($data[$c] ?? null) === null || $other->{$c} === null || (string) $other->{$c} === (string) $data[$c]));
    }
}
