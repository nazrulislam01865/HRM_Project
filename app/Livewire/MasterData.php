<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Position;
use Illuminate\Validation\Rule;
use Livewire\Component;

class MasterData extends Component
{
    public string $departmentName = '';

    public ?int $selectedDepartmentId = null;

    public string $positionName = '';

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

    public function addPosition(): void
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
        ], [], ['selectedDepartmentId' => 'department', 'positionName' => 'position name']);

        Position::create([
            'department_id' => $this->selectedDepartmentId,
            'name' => trim($this->positionName),
        ]);
        $this->reset('positionName');
    }

    public function togglePosition(int $id): void
    {
        $position = Position::findOrFail($id);
        $position->update(['is_active' => ! $position->is_active]);
    }

    public function render()
    {
        return view('livewire.master-data', [
            'departments' => Department::with('positions')->orderBy('name')->get(),
        ]);
    }
}
