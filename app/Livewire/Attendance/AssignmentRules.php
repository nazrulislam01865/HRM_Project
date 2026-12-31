<?php

namespace App\Livewire\Attendance;

use App\Livewire\Leave\SetupPage;
use App\Models\AttendanceAssignmentRule;
use App\Models\AttendanceLocation;
use App\Models\AttendancePolicy;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\WorkSchedule;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\PolicyResolver;
use App\Services\Leave\DayCounter;
use App\Services\Leave\PlanResolver;
use Illuminate\Database\Eloquent\Model;

/** LA-14: which employees get which policy and shift. */
class AssignmentRules extends SetupPage
{
    protected string $branch = 'attendance_assignment';

    public ?int $testId = null;

    protected function extra(): array
    {
        $employee = $this->testId ? Employee::find($this->testId) : null;
        $rule = $employee ? app(PolicyResolver::class)->ruleFor($employee) : null;

        return ['livewire.attendance.test-employee', [
            'location' => $rule?->location,
            'people' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'tested' => $employee, 'policy' => $rule?->policy, 'shift' => $employee ? app(DayCounter::class)->scheduleFor($employee) : null,
        ]];
    }

    protected function model(): string
    {
        return AttendanceAssignmentRule::class;
    }

    protected function title(): string
    {
        return 'Attendance assignment';
    }

    protected function subtitle(): string
    {
        return 'The highest priority match wins. An empty condition matches everyone. People without a policy are never marked absent.';
    }

    protected function isLive(Model|array $row): bool
    {
        return (bool) $row['is_active'];
    }

    protected function fields(): array
    {
        $any = ['' => 'Any'];

        return [
            'attendance_policy_id' => ['label' => 'Policy', 'type' => 'select', 'options' => ['' => 'Choose…'] + AttendancePolicy::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['required', $this->inCompany('attendance_policies')]],
            'work_schedule_id' => ['label' => 'Shift', 'type' => 'select', 'options' => ['' => 'Schedule of their country'] + WorkSchedule::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('work_schedules')]],
            'attendance_location_id' => ['label' => 'Location', 'type' => 'select', 'options' => ['' => 'Anywhere'] + AttendanceLocation::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('attendance_locations')], 'hint' => 'Where office check-ins are accepted. Home days are not affected.'],
            'priority' => ['label' => 'Priority', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:999']],
            'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'default' => today()->toDateString(), 'rules' => ['required', 'date']],
            'employment_type' => ['label' => 'Employment type', 'type' => 'select', 'options' => $any + array_combine(Employee::EMPLOYMENT_TYPES, Employee::EMPLOYMENT_TYPES), 'rules' => ['nullable', 'string']],
            'department_id' => ['label' => 'Department', 'type' => 'select', 'options' => $any + Department::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('departments')]],
            'grade_id' => ['label' => 'Grade', 'type' => 'select', 'options' => $any + Grade::orderBy('level')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('grades')]],
            'country' => ['label' => 'Country', 'type' => 'select', 'options' => $any + array_combine(Employee::COUNTRIES, Employee::COUNTRIES), 'rules' => ['nullable', 'string']],
            'employee_id' => ['label' => 'One employee only', 'type' => 'select', 'options' => $any + Employee::orderBy('display_name')->pluck('display_name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('employees')]],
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
        app(DayBuilder::class)->catchUp($row->company_id);
    }

    protected function rows()
    {
        return AttendanceAssignmentRule::with('policy', 'schedule', 'location')->orderByDesc('priority')->get();
    }

    protected function columns(): array
    {
        $departments = Department::pluck('name', 'id');
        $resolver = app(PolicyResolver::class);
        $rules = $resolver->rules(auth()->user()->company_id);
        $won = Employee::get()->countBy(fn ($e) => $resolver->ruleFor($e, null, $rules)?->id ?? 0);

        return ['Priority' => fn ($r) => $r->priority, 'Policy' => fn ($r) => $r->policy?->name, 'Shift' => fn ($r) => $r->schedule?->name ?? 'Schedule of their country',
            'Location' => fn ($r) => $r->location?->name ?? 'Anywhere',
            'Matches' => fn ($r) => implode(' · ', array_filter([$r->employment_type, $departments[$r->department_id] ?? null, $r->country,
                $r->employee_id ? 'one employee' : null, $r->grade_id ? 'a grade' : null])) ?: 'Everyone',
            'Effective from' => fn ($r) => $r->effective_from->format('d M Y'), 'Employees' => fn ($r) => $won[$r->id] ?? 0,
            'Status' => fn ($r) => $r->is_active ? 'Active' : 'Inactive'];
    }
}
