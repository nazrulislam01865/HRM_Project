<?php

namespace App\Livewire\Leave;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\LeaveAssignmentRule;
use App\Models\LeavePlan;
use App\Services\Leave\Entitlements;
use App\Services\Leave\PlanResolver;
use Illuminate\Database\Eloquent\Model;

/** LA-05: which employees get which plan. */
class AssignmentRules extends SetupPage
{
    protected string $branch = 'leave_assignment';

    public ?int $testId = null;

    protected function extra(): array
    {
        $employee = $this->testId ? Employee::find($this->testId) : null;

        return ['livewire.leave.test-employee', [
            'people' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'tested' => $employee, 'matched' => $employee ? app(PlanResolver::class)->planFor($employee) : null,
        ]];
    }

    protected function model(): string
    {
        return LeaveAssignmentRule::class;
    }

    protected function title(): string
    {
        return 'Assignment rules';
    }

    protected function subtitle(): string
    {
        return 'The highest priority match wins. An empty condition matches everyone.';
    }

    protected function isLive(Model|array $row): bool
    {
        return (bool) $row['is_active'];
    }

    protected function fields(): array
    {
        $any = ['' => 'Any'];

        return [
            'leave_plan_id' => ['label' => 'Plan', 'type' => 'select', 'options' => ['' => 'Choose…'] + LeavePlan::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['required', $this->inCompany('leave_plans')]],
            'priority' => ['label' => 'Priority', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:999']],
            'employment_type' => ['label' => 'Employment type', 'type' => 'select', 'options' => $any + array_combine(Employee::EMPLOYMENT_TYPES, Employee::EMPLOYMENT_TYPES), 'rules' => ['nullable', 'string']],
            'department_id' => ['label' => 'Department', 'type' => 'select', 'options' => $any + Department::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('departments')]],
            'grade_id' => ['label' => 'Grade', 'type' => 'select', 'options' => $any + Grade::orderBy('level')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('grades')]],
            'country' => ['label' => 'Country', 'type' => 'select', 'options' => $any + array_combine(Employee::COUNTRIES, Employee::COUNTRIES), 'rules' => ['nullable', 'string']],
            'employee_id' => ['label' => 'One employee only', 'type' => 'select', 'options' => $any + Employee::orderBy('display_name')->pluck('display_name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('employees')]],
            'min_service_months' => ['label' => 'Months of service needed', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:600']],
            'is_active' => ['label' => 'Active', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    protected function check(array $data): array
    {
        return $data['is_active'] && app(PlanResolver::class)->conflict($data, auth()->user()->company_id, $this->editingId, $this->model())
            ? ['priority' => 'Another active rule with this priority can match the same person. Use a different priority.'] : [];
    }

    protected function saved(Model $row): void
    {
        app(Entitlements::class)->run(auth()->user()->company_id);
    }

    protected function rows()
    {
        return LeaveAssignmentRule::with('plan')->orderByDesc('priority')->get();
    }

    protected function columns(): array
    {
        $departments = Department::pluck('name', 'id');

        return ['Priority' => fn ($r) => $r->priority, 'Plan' => fn ($r) => $r->plan?->name,
            'Matches' => fn ($r) => implode(' · ', array_filter([$r->employment_type, $departments[$r->department_id] ?? null, $r->country,
                $r->employee_id ? 'one employee' : null, $r->grade_id ? 'a grade' : null, $r->min_service_months ? $r->min_service_months.'+ months' : null])) ?: 'Everyone',
            'Employees on plan' => fn ($r) => Employee::get()->filter(fn ($e) => app(PlanResolver::class)->planFor($e)?->id === $r->leave_plan_id)->count(),
            'Status' => fn ($r) => $r->is_active ? 'Active' : 'Inactive'];
    }
}
