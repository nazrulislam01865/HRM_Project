<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Employee;
use Livewire\Component;
use Livewire\WithPagination;

class EmployeeDirectory extends Component
{
    use WithPagination;

    public string $search = '';

    public string $country = '';

    public ?int $departmentId = null;

    public string $status = '';

    public int $perPage = 10;

    public function updated($property): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'country', 'departmentId', 'status');
        $this->resetPage();
    }

    public function render()
    {
        $employees = Employee::with(['department', 'position'])
            ->when($this->search, function ($q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';
                $q->where(fn ($w) => $w->where('display_name', 'ilike', $term)
                    ->orWhere('employee_code', 'ilike', $term)
                    ->orWhere('work_email', 'ilike', $term)
                    ->orWhereHas('position', fn ($p) => $p->where('name', 'ilike', $term)));
            })
            ->when($this->country, fn ($q) => $q->where('work_country', $this->country))
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->orderBy('employee_code')
            ->paginate(in_array($this->perPage, [10, 20]) ? $this->perPage : 10);

        return view('livewire.employee-directory', [
            'employees' => $employees,
            'total' => Employee::count(),
            'active' => Employee::where('status', 'active')->count(),
            'onLeave' => Employee::where('status', 'on_leave')->count(),
            'remote' => Employee::where('work_arrangement', 'Remote')->count(),
            'departments' => Department::orderBy('name')->get(),
            'countries' => Employee::COUNTRIES,
        ]);
    }
}
