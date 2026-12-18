<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Grade;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Grades Master: pay and seniority bands that positions use as their default grade. */
class Grades extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $gradeName = '';

    public ?int $gradeLevel = null;

    public string $gradeDescription = '';

    public bool $gradeActive = true;

    public function openModal(?int $id = null): void
    {
        $this->resetErrorBag();
        $this->reset('gradeName', 'gradeLevel', 'gradeDescription', 'editingId');
        $this->gradeActive = true;

        if ($id) {
            $grade = Grade::findOrFail($id);
            $this->editingId = $grade->id;
            $this->gradeName = $grade->name;
            $this->gradeLevel = $grade->level;
            $this->gradeDescription = (string) $grade->description;
            $this->gradeActive = $grade->is_active;
        } else {
            // Suggest the next free level.
            $this->gradeLevel = (int) Grade::max('level') + 1;
        }

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->resetErrorBag();
        $this->showModal = false;
    }

    #[\App\Support\RequiresPermission('grades.create', 'grades.update')]
    public function addGrade(): void
    {
        $this->save(keepOpen: false);
    }

    #[\App\Support\RequiresPermission('grades.create')]
    public function addGradeAndAddAnother(): void
    {
        $this->save(keepOpen: true);
    }

    private function save(bool $keepOpen): void
    {
        $companyId = auth()->user()->company_id;
        $editing = $this->editingId ? Grade::findOrFail($this->editingId) : null;
        abort_unless(auth()->user()->can($editing ? 'grades.update' : 'grades.create'), 403);

        $this->validate([
            'gradeName' => [
                'required', 'string', 'max:100',
                Rule::unique('grades', 'name')->where('company_id', $companyId)->ignore($editing?->id),
            ],
            'gradeLevel' => [
                'required', 'integer', 'min:1', 'max:99',
                Rule::unique('grades', 'level')->where('company_id', $companyId)->ignore($editing?->id),
            ],
            'gradeDescription' => ['nullable', 'string', 'max:255'],
        ], [], ['gradeName' => 'grade name', 'gradeLevel' => 'grade level']);

        $data = [
            'name' => trim($this->gradeName),
            'level' => $this->gradeLevel,
            'description' => trim($this->gradeDescription) ?: null,
            'is_active' => $this->gradeActive,
        ];

        if ($editing) {
            $editing->update($data);
            AuditLog::record('Grade updated', 'Grade', $editing->code.' '.$editing->name);
        } else {
            $created = Grade::create($data);
            AuditLog::record('Grade added', 'Grade', $created->code.' '.$created->name);
        }

        if ($keepOpen && ! $editing) {
            $this->reset('gradeName', 'gradeDescription');
            $this->gradeLevel = (int) Grade::max('level') + 1;
            $this->gradeActive = true;
            $this->resetErrorBag();
            session()->flash('status', 'Grade saved. Add another below.');

            return;
        }

        $this->showModal = false;
        session()->flash('status', 'Grade saved.');
    }

    #[\App\Support\RequiresPermission('grades.delete')]
    public function delete(int $id): void
    {
        $grade = Grade::withCount(['positions', 'employees'])->findOrFail($id);

        if ($grade->positions_count || $grade->employees_count) {
            session()->flash('error', "{$grade->name} is used by {$grade->positions_count} position(s) and {$grade->employees_count} employee(s). Deactivate it instead.");

            return;
        }

        AuditLog::record('Grade deleted', 'Grade', $grade->code.' '.$grade->name);
        $grade->delete();
        session()->flash('status', 'Grade deleted.');
    }

    public function render()
    {
        return view('livewire.grades', [
            'grades' => Grade::withCount(['positions', 'employees'])->orderBy('level')->get(),
        ]);
    }
}
