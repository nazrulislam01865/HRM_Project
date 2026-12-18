<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Grade;
use App\Models\Position;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Department & Position master list with add, edit, delete and export. */
class MasterData extends Component
{
    // List controls
    public string $search = '';

    public ?int $filterDepartmentId = null;

    public ?int $filterGradeId = null;

    /** @var array<int, int> department ids shown expanded */
    public array $expanded = [];

    // Department modal
    public bool $showDepartmentModal = false;

    public ?int $editingDepartmentId = null;

    public string $departmentName = '';

    public string $departmentCode = '';

    public ?int $parentDepartmentId = null;

    public string $departmentDescription = '';

    public bool $departmentActive = true;

    // Position modal
    public bool $showPositionModal = false;

    public ?int $editingPositionId = null;

    public ?int $selectedDepartmentId = null;

    public string $positionName = '';

    public string $positionCode = '';

    public ?int $positionGradeId = null;

    public bool $positionActive = true;

    public function toggleExpand(int $id): void
    {
        $this->expanded = in_array($id, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$id]))
            : [...$this->expanded, $id];
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filterDepartmentId', 'filterGradeId');
    }

    // ---- Departments ----

    public function openDepartment(?int $id = null): void
    {
        $this->resetErrorBag();
        $this->reset('departmentName', 'departmentCode', 'parentDepartmentId', 'departmentDescription', 'editingDepartmentId');
        $this->departmentActive = true;

        if ($id) {
            $department = Department::findOrFail($id);
            $this->editingDepartmentId = $department->id;
            $this->departmentName = $department->name;
            $this->departmentCode = (string) $department->code;
            $this->parentDepartmentId = $department->parent_id;
            $this->departmentDescription = (string) $department->description;
            $this->departmentActive = $department->is_active;
        } else {
            $this->departmentCode = Department::suggestCode();
        }

        $this->showDepartmentModal = true;
    }

    public function closeDepartment(): void
    {
        $this->resetErrorBag();
        $this->showDepartmentModal = false;
    }

    #[\App\Support\RequiresPermission('org_structure.create', 'org_structure.update')]
    public function addDepartment(): void
    {
        $this->saveDepartment(keepOpen: false);
    }

    #[\App\Support\RequiresPermission('org_structure.create')]
    public function addDepartmentAndAddAnother(): void
    {
        $this->saveDepartment(keepOpen: true);
    }

    private function saveDepartment(bool $keepOpen): void
    {
        $companyId = auth()->user()->company_id;
        $editing = $this->editingDepartmentId ? Department::findOrFail($this->editingDepartmentId) : null;
        abort_unless(auth()->user()->can($editing ? 'org_structure.update' : 'org_structure.create'), 403);

        $this->validate([
            'departmentName' => [
                'required', 'string', 'max:100',
                Rule::unique('departments', 'name')->where('company_id', $companyId)->ignore($editing?->id),
            ],
            'departmentCode' => [
                'nullable', 'string', 'max:20',
                Rule::unique('departments', 'code')->where('company_id', $companyId)->ignore($editing?->id),
            ],
            'parentDepartmentId' => [
                'nullable',
                Rule::exists('departments', 'id')->where('company_id', $companyId),
                function ($attribute, $value, $fail) use ($editing) {
                    if ($editing && ($value == $editing->id || in_array((int) $value, $editing->descendantIds(), true))) {
                        $fail('A department cannot be placed under itself or one of its own sub-departments.');
                    }
                },
            ],
            'departmentDescription' => ['nullable', 'string', 'max:500'],
        ], [], [
            'departmentName' => 'department name',
            'departmentCode' => 'department code',
            'parentDepartmentId' => 'parent department',
        ]);

        $data = [
            'name' => trim($this->departmentName),
            'code' => trim($this->departmentCode) ?: null,
            'parent_id' => $this->parentDepartmentId,
            'description' => trim($this->departmentDescription) ?: null,
            'is_active' => $this->departmentActive,
        ];

        if ($editing) {
            $editing->update($data + ['code' => $data['code'] ?? $editing->code]);
            AuditLog::record('Department updated', 'Department', $editing->code.' '.$editing->name);
        } else {
            $created = Department::create($data);
            AuditLog::record('Department added', 'Department', $created->code.' '.$created->name);
        }

        if ($keepOpen && ! $editing) {
            $this->reset('departmentName', 'parentDepartmentId', 'departmentDescription');
            $this->departmentCode = Department::suggestCode();
            $this->departmentActive = true;
            $this->resetErrorBag();
            session()->flash('status', 'Department saved. Add another below.');

            return;
        }

        $this->showDepartmentModal = false;
        session()->flash('status', 'Department saved.');
    }

    #[\App\Support\RequiresPermission('org_structure.delete')]
    public function deleteDepartment(int $id): void
    {
        $department = Department::withCount(['positions', 'employees', 'children'])->findOrFail($id);

        if ($department->positions_count || $department->employees_count || $department->children_count) {
            session()->flash('error', "{$department->name} still has positions, employees or sub-departments. Deactivate it instead.");

            return;
        }

        AuditLog::record('Department deleted', 'Department', $department->code.' '.$department->name);
        $department->delete();
        session()->flash('status', 'Department deleted.');
    }

    // ---- Positions ----

    public function openPosition(?int $id = null, ?int $departmentId = null): void
    {
        $this->resetErrorBag();
        $this->reset('positionName', 'positionCode', 'positionGradeId', 'editingPositionId', 'selectedDepartmentId');
        $this->positionActive = true;

        if ($id) {
            $position = Position::findOrFail($id);
            $this->editingPositionId = $position->id;
            $this->selectedDepartmentId = $position->department_id;
            $this->positionName = $position->name;
            $this->positionCode = (string) $position->code;
            $this->positionGradeId = $position->grade_id;
            $this->positionActive = $position->is_active;
        } elseif ($departmentId) {
            $this->selectedDepartmentId = $departmentId;
        }

        $this->showPositionModal = true;
    }

    public function closePosition(): void
    {
        $this->resetErrorBag();
        $this->showPositionModal = false;
    }

    #[\App\Support\RequiresPermission('org_structure.create', 'org_structure.update')]
    public function addPosition(): void
    {
        $this->savePosition(keepOpen: false);
    }

    #[\App\Support\RequiresPermission('org_structure.create')]
    public function addPositionAndAddAnother(): void
    {
        $this->savePosition(keepOpen: true);
    }

    private function savePosition(bool $keepOpen): void
    {
        $companyId = auth()->user()->company_id;
        $editing = $this->editingPositionId ? Position::findOrFail($this->editingPositionId) : null;
        abort_unless(auth()->user()->can($editing ? 'org_structure.update' : 'org_structure.create'), 403);

        $this->validate([
            'selectedDepartmentId' => [
                'required',
                Rule::exists('departments', 'id')->where('company_id', $companyId),
            ],
            'positionName' => [
                'required', 'string', 'max:100',
                Rule::unique('positions', 'name')->where('department_id', $this->selectedDepartmentId)->ignore($editing?->id),
            ],
            'positionCode' => [
                'nullable', 'string', 'max:30',
                Rule::unique('positions', 'code')->where('company_id', $companyId)->ignore($editing?->id),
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

        $data = [
            'department_id' => $this->selectedDepartmentId,
            'name' => trim($this->positionName),
            'code' => trim($this->positionCode) ?: null,
            'grade_id' => $this->positionGradeId,
            'is_active' => $this->positionActive,
        ];

        if ($editing) {
            $editing->update($data + ['code' => $data['code'] ?? $editing->code]);
            AuditLog::record('Position updated', 'Position', $editing->code.' '.$editing->name);
        } else {
            $created = Position::create($data);
            AuditLog::record('Position added', 'Position', $created->code.' '.$created->name);
        }

        // Open the department so the new position is visible straight away.
        if (! in_array($this->selectedDepartmentId, $this->expanded, true)) {
            $this->expanded[] = $this->selectedDepartmentId;
        }

        if ($keepOpen && ! $editing) {
            // Keep the department so several positions can be added in a row.
            $this->reset('positionName', 'positionCode', 'positionGradeId');
            $this->positionActive = true;
            $this->resetErrorBag();
            session()->flash('status', 'Position saved. Add another below.');

            return;
        }

        $this->reset('positionName', 'positionCode', 'positionGradeId', 'selectedDepartmentId', 'editingPositionId');
        $this->positionActive = true;
        $this->showPositionModal = false;
        session()->flash('status', 'Position saved.');
    }

    #[\App\Support\RequiresPermission('org_structure.delete')]
    public function deletePosition(int $id): void
    {
        $position = Position::withCount('employees')->findOrFail($id);

        if ($position->employees_count) {
            session()->flash('error', "{$position->name} is assigned to {$position->employees_count} employee(s). Deactivate it instead.");

            return;
        }

        AuditLog::record('Position deleted', 'Position', $position->code.' '.$position->name);
        $position->delete();
        session()->flash('status', 'Position deleted.');
    }

    #[\App\Support\RequiresPermission('org_structure.export')]
    public function export()
    {
        $rows = Department::with('positions.grade')->orderBy('name')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Department code', 'Department', 'Position code', 'Position', 'Default grade', 'Status']);
            foreach ($rows as $department) {
                foreach ($department->positions as $position) {
                    fputcsv($out, [
                        $department->code, $department->name, $position->code, $position->name,
                        $position->grade ? 'Grade '.$position->grade->level.' - '.$position->grade->name : '',
                        $position->is_active ? 'Active' : 'Inactive',
                    ]);
                }
            }
            fclose($out);
        }, 'departments-positions.csv', ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        $search = mb_strtolower(trim($this->search));
        $allDepartments = Department::with(['positions.grade'])->orderBy('name')->get();

        // Apply the list filters. A department shows when it matches itself or any of its positions match.
        $departments = $allDepartments
            ->when($this->filterDepartmentId, fn ($c) => $c->where('id', $this->filterDepartmentId))
            ->map(function (Department $department) use ($search) {
                $departmentMatches = $search === ''
                    || str_contains(mb_strtolower($department->name.' '.$department->code), $search);

                $department->visiblePositions = $department->positions
                    ->when($this->filterGradeId, fn ($c) => $c->where('grade_id', $this->filterGradeId))
                    ->filter(fn (Position $p) => $departmentMatches
                        || str_contains(mb_strtolower($p->name.' '.$p->code), $search))
                    ->sortBy('code')
                    ->values();

                $department->listed = $this->filterGradeId || $search !== ''
                    ? ($department->visiblePositions->isNotEmpty() || ($departmentMatches && ! $this->filterGradeId))
                    : true;

                return $department;
            })
            ->filter(fn (Department $d) => $d->listed)
            ->values();

        $grades = Grade::orderBy('level')->get();

        return view('livewire.master-data', [
            'departments' => $departments,
            'departmentOptions' => $allDepartments,
            'activeDepartments' => $allDepartments->where('is_active', true),
            'grades' => $grades,
            'activeGrades' => $grades->where('is_active', true),
            'totalDepartments' => $allDepartments->count(),
            'totalPositions' => $allDepartments->sum(fn ($d) => $d->positions->count()),
            'gradeRange' => $grades->isEmpty() ? 'Not set up' : 'Grade '.$grades->min('level').' - Grade '.$grades->max('level'),
            'forceOpen' => $this->filterGradeId || trim($this->search) !== '',
        ]);
    }
}
