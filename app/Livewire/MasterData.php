<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Grade;
use App\Models\Position;
use Illuminate\Validation\Rule;
use Livewire\Component;

class MasterData extends Component
{
    public string $departmentName = '';

    public string $gradeName = '';

    public ?int $gradeLevel = null;

    public string $gradeDescription = '';

    // Add Position modal
    public bool $showPositionModal = false;

    public ?int $selectedDepartmentId = null;

    public string $positionName = '';

    public string $positionCode = '';

    public ?int $positionGradeId = null;

    public bool $positionActive = true;

    public function addDepartment(): void
    {
        $companyId = auth()->user()->company_id;

        $this->validate([
            'departmentName' => [
                'required', 'string', 'max:100',
                Rule::unique('departments', 'name')->where('company_id', $companyId),
            ],
        ]);

        Department::create(['name' => trim($this->departmentName)]);
        $this->reset('departmentName');
    }

    public function toggleDepartment(int $id): void
    {
        $department = Department::findOrFail($id);
        $department->update(['is_active' => ! $department->is_active]);
    }

    public function addGrade(): void
    {
        $companyId = auth()->user()->company_id;

        $this->validate([
            'gradeName' => [
                'required', 'string', 'max:100',
                Rule::unique('grades', 'name')->where('company_id', $companyId),
            ],
            'gradeLevel' => [
                'required', 'integer', 'min:1', 'max:99',
                Rule::unique('grades', 'level')->where('company_id', $companyId),
            ],
            'gradeDescription' => ['nullable', 'string', 'max:255'],
        ], [], ['gradeName' => 'grade name', 'gradeLevel' => 'grade level']);

        Grade::create([
            'name' => trim($this->gradeName),
            'level' => $this->gradeLevel,
            'description' => trim($this->gradeDescription) ?: null,
        ]);
        $this->reset('gradeName', 'gradeLevel', 'gradeDescription');
    }

    public function toggleGrade(int $id): void
    {
        $grade = Grade::findOrFail($id);
        $grade->update(['is_active' => ! $grade->is_active]);
    }

    public function openPosition(): void
    {
        $this->resetErrorBag();
        $this->reset('positionName', 'positionCode', 'positionGradeId');
        $this->positionActive = true;
        $this->showPositionModal = true;
    }

    public function closePosition(): void
    {
        $this->resetErrorBag();
        $this->showPositionModal = false;
    }

    public function addPosition(): void
    {
        $this->savePosition(keepOpen: false);
    }

    public function addPositionAndAddAnother(): void
    {
        $this->savePosition(keepOpen: true);
    }

    private function savePosition(bool $keepOpen): void
    {
        $companyId = auth()->user()->company_id;

        $this->validate([
            'selectedDepartmentId' => [
                'required',
                Rule::exists('departments', 'id')->where('company_id', $companyId),
            ],
            'positionName' => [
                'required', 'string', 'max:100',
                Rule::unique('positions', 'name')->where('department_id', $this->selectedDepartmentId),
            ],
            'positionCode' => [
                'nullable', 'string', 'max:30',
                Rule::unique('positions', 'code')->where('company_id', $companyId),
            ],
            'positionGradeId' => [
                'nullable',
                Rule::exists('grades', 'id')->where('company_id', $companyId),
            ],
        ], [], [
            'selectedDepartmentId' => 'department',
            'positionName' => 'position title',
            'positionCode' => 'position code',
            'positionGradeId' => 'default grade',
        ]);

        Position::create([
            'department_id' => $this->selectedDepartmentId,
            'name' => trim($this->positionName),
            'code' => trim($this->positionCode) ?: null,
            'grade_id' => $this->positionGradeId,
            'is_active' => $this->positionActive,
        ]);

        if ($keepOpen) {
            // Keep the department so several positions can be added in a row.
            $this->reset('positionName', 'positionCode', 'positionGradeId');
            $this->positionActive = true;
            $this->resetErrorBag();
            session()->flash('status', 'Position saved. Add another below.');

            return;
        }

        $this->reset('positionName', 'positionCode', 'positionGradeId', 'selectedDepartmentId');
        $this->positionActive = true;
        $this->showPositionModal = false;
    }

    public function togglePosition(int $id): void
    {
        $position = Position::findOrFail($id);
        $position->update(['is_active' => ! $position->is_active]);
    }

    public function render()
    {
        return view('livewire.master-data', [
            'departments' => Department::with(['positions.grade'])->orderBy('name')->get(),
            'grades' => Grade::orderBy('level')->get(),
            'activeGrades' => Grade::where('is_active', true)->orderBy('level')->get(),
            'activeDepartments' => Department::where('is_active', true)->orderBy('name')->get(),
        ]);
    }
}
