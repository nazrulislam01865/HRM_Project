<?php

namespace App\Services\Attendance;

use App\Models\AttendanceAssignmentRule;
use App\Models\Employee;
use App\Services\Leave\PlanResolver;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** The attendance policy and shift of an employee on a day: the highest-priority matching rule in effect. */
class PolicyResolver
{
    /** @param  Collection<int, AttendanceAssignmentRule>|null  $rules  loaded once by whoever asks for many people */
    public function ruleFor(Employee $employee, ?CarbonInterface $on = null, ?Collection $rules = null): ?AttendanceAssignmentRule
    {
        $day = ($on ?? today())->toDateString();

        return ($rules ?? $this->rules($employee->company_id))->first(fn (AttendanceAssignmentRule $rule) => $rule->policy->status === 'active'
            && $rule->effective_from->toDateString() <= $day && $rule->policy->effective_from->toDateString() <= $day && PlanResolver::matches($rule, $employee));
    }

    /** @return Collection<int, AttendanceAssignmentRule> */
    public function rules(int $companyId): Collection
    {
        return AttendanceAssignmentRule::withoutGlobalScopes()->with('policy', 'schedule', 'location')->where('company_id', $companyId)
            ->where('is_active', true)->orderByDesc('priority')->orderBy('id')->get();
    }
}
