<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Grade;
use App\Models\Position;
use App\Support\RequiresPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Onboarding / promotion / transfer: sets an employee's department, position, grade and line manager. */
class RoleAssignment extends Component
{
    public ?int $employeeId = null;

    public string $actionType = 'onboarding';

    public ?int $departmentId = null;

    public ?int $positionId = null;

    public ?int $gradeId = null;

    public ?int $managerId = null;

    public string $effectiveDate = '';

    public string $remarks = '';

    public function mount(): void
    {
        $this->effectiveDate = now()->toDateString();

        // Opened from an employee profile: /role-assignments?employee=5
        $id = (int) request()->query('employee');
        if ($id && Employee::whereKey($id)->exists()) {
            $this->employeeId = $id;
            $this->updatedEmployeeId();
        }
    }

    public function setAction(string $type): void
    {
        if (array_key_exists($type, EmployeeAssignment::ACTIONS)) {
            $this->actionType = $type;
        }
    }

    /** Start from what the employee has today so only the changes need to be entered. */
    public function updatedEmployeeId(): void
    {
        $this->resetErrorBag();
        $employee = $this->employeeId ? Employee::find($this->employeeId) : null;

        $this->departmentId = $employee?->department_id;
        $this->positionId = $employee?->position_id;
        $this->gradeId = $employee?->grade_id ?? $employee?->position?->grade_id;
        $this->managerId = $employee?->reporting_manager_id;
    }

    public function updatedDepartmentId(): void
    {
        // A position belongs to one department, so a different department clears it.
        if ($this->positionId && Position::whereKey($this->positionId)->value('department_id') != $this->departmentId) {
            $this->positionId = null;
            $this->gradeId = null;
        }
        if ($this->managerId && Employee::whereKey($this->managerId)->value('department_id') != $this->departmentId) {
            $this->managerId = null;
        }
    }

    /** The grade follows the position's default; it stays editable for increments. */
    public function updatedPositionId(): void
    {
        $this->gradeId = $this->positionId ? Position::whereKey($this->positionId)->value('grade_id') : null;
    }

    public function cancel()
    {
        return $this->redirectRoute('employees', navigate: true);
    }

    #[RequiresPermission('role_assignments.update')]
    public function save(): void
    {
        $companyId = auth()->user()->company_id;

        $this->validate([
            'employeeId' => ['required', Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'actionType' => ['required', Rule::in(array_keys(EmployeeAssignment::ACTIONS))],
            'departmentId' => ['required', Rule::exists('departments', 'id')->where('company_id', $companyId)],
            'positionId' => ['required', Rule::exists('positions', 'id')->where('department_id', $this->departmentId)],
            'gradeId' => ['required', Rule::exists('grades', 'id')->where('company_id', $companyId)],
            'managerId' => [
                'nullable',
                Rule::exists('employees', 'id')->where('company_id', $companyId)->where('department_id', $this->departmentId),
                Rule::notIn([$this->employeeId]),
                function ($attribute, $value, $fail) {
                    // The manager must not already report (directly or further down) to this employee.
                    $seen = [];
                    $current = $value;
                    while ($current && ! in_array($current, $seen, true)) {
                        if ((int) $current === (int) $this->employeeId) {
                            $fail('That manager reports to this employee already, which would create a loop.');

                            return;
                        }
                        $seen[] = $current;
                        $current = Employee::whereKey($current)->value('reporting_manager_id');
                    }
                },
            ],
            'effectiveDate' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'positionId.exists' => 'Choose a position that belongs to the selected department.',
            'managerId.not_in' => 'An employee cannot report to themselves.', 'managerId.exists' => 'The line manager must be in the same department.',
        ], [
            'employeeId' => 'employee', 'departmentId' => 'department', 'positionId' => 'position',
            'gradeId' => 'grade', 'managerId' => 'line manager', 'effectiveDate' => 'effective date',
        ]);

        $employee = Employee::with(['department', 'position', 'grade', 'manager'])->findOrFail($this->employeeId);
        $snapshot = fn (?Employee $e) => [
            'department' => $e?->department?->name, 'position' => $e?->position?->name,
            'grade' => $e?->grade ? 'Grade '.$e->grade->level : null, 'manager' => $e?->manager?->display_name,
        ];
        $before = $snapshot($employee);

        DB::transaction(function () use ($employee) {
            $employee->update([
                'department_id' => $this->departmentId, 'position_id' => $this->positionId,
                'grade_id' => $this->gradeId, 'reporting_manager_id' => $this->managerId,
            ]);

            EmployeeAssignment::create([
                'employee_id' => $employee->id, 'action_type' => $this->actionType,
                'effective_date' => $this->effectiveDate, 'department_id' => $this->departmentId,
                'position_id' => $this->positionId, 'grade_id' => $this->gradeId, 'manager_id' => $this->managerId,
                'remarks' => trim($this->remarks) ?: null, 'created_by' => auth()->id(),
            ]);
        });

        $employee->load(['department', 'position', 'grade', 'manager']);
        $after = $snapshot($employee);

        // Keep the readable before/after on the history row and in the audit log.
        EmployeeAssignment::where('employee_id', $employee->id)->latest('id')->first()
            ?->update(['before' => $before, 'after' => $after]);
        AuditLog::record(
            EmployeeAssignment::ACTIONS[$this->actionType].' assignment saved', 'Employee',
            $employee->employee_code.' '.$employee->display_name,
            ['from' => $before, 'to' => $after]
        );

        session()->flash('status', EmployeeAssignment::ACTIONS[$this->actionType].' assignment saved for '.$employee->display_name.'.');
        $this->reset('employeeId', 'departmentId', 'positionId', 'gradeId', 'managerId', 'remarks');
        $this->actionType = 'onboarding';
        $this->effectiveDate = now()->toDateString();
    }

    public function render()
    {
        $employees = Employee::with(['department', 'position'])->orderBy('display_name')->get();
        $employee = $this->employeeId ? $employees->firstWhere('id', $this->employeeId) : null;
        $position = $this->positionId ? Position::with('grade')->find($this->positionId) : null;
        $manager = $this->managerId ? $employees->firstWhere('id', $this->managerId) : null;
        $department = $this->departmentId ? Department::find($this->departmentId) : null;

        return view('livewire.role-assignment', [
            'employees' => $employees,
            'employee' => $employee,
            'manager' => $manager,
            'selectedDepartment' => $department,
            'selectedPosition' => $position,
            'departments' => Department::where('is_active', true)->orderBy('name')->get(),
            'positions' => $this->departmentId
                ? Position::where('department_id', $this->departmentId)->where('is_active', true)->orderBy('name')->get()
                : collect(),
            'grades' => Grade::where('is_active', true)->orderBy('level')->get(),
            'defaultGrade' => $position?->grade,
            'history' => EmployeeAssignment::with('employee')->latest('id')->limit(10)->get(),
        ]);
    }
}
