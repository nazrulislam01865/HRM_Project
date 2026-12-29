<?php

namespace App\Livewire\Concerns;

use App\Models\Employee;
use App\Services\EmployeeRemoval;

/** Archive, restore and delete with a confirmation window. Used by the directory and the profile page. */
trait RemovesEmployees
{
    /** '', archive or delete */
    public string $removing = '';

    public ?int $removingId = null;

    /** Typed by the user before a delete: must match the employee ID. */
    public string $removeCode = '';

    public function askArchive(int $id): void
    {
        $this->ask('archive', $id);
    }

    public function askDelete(int $id): void
    {
        $this->ask('delete', $id);
    }

    public function cancelRemoval(): void
    {
        $this->reset('removing', 'removingId', 'removeCode');
        $this->resetErrorBag('removeCode');
    }

    public function archiveEmployee(EmployeeRemoval $removal): void
    {
        $employee = $this->removable('archive', (int) $this->removingId);
        $removal->archive($employee);
        session()->flash('status', $employee->display_name.' was archived.');
        $this->cancelRemoval();
        $this->afterRemoval();
    }

    public function restoreEmployee(int $id, EmployeeRemoval $removal): void
    {
        $employee = $this->removable('archive', $id);
        $removal->restore($employee);
        session()->flash('status', $employee->display_name.' was restored.');
        $this->afterRemoval();
    }

    public function deleteEmployee(EmployeeRemoval $removal): void
    {
        $employee = $this->removable('delete', (int) $this->removingId);
        if (mb_strtoupper(trim($this->removeCode)) !== mb_strtoupper($employee->employee_code)) {
            $this->addError('removeCode', 'Type the employee ID exactly as shown.');

            return;
        }
        $removal->delete($employee);
        session()->flash('status', $employee->display_name.' was deleted.');
        $this->cancelRemoval();
        $this->afterRemoval();
    }

    protected function afterRemoval(): void {}

    /** The employee the window is about, for the view. */
    protected function removalData(): array
    {
        $employee = $this->removingId ? Employee::withArchived()->find($this->removingId) : null;

        return [
            'removalEmployee' => $employee,
            'removalReports' => $employee ? Employee::where('reporting_manager_id', $employee->id)->count() : 0,
        ];
    }

    private function ask(string $what, int $id): void
    {
        $this->removable($what, $id);
        $this->cancelRemoval();
        $this->removing = $what;
        $this->removingId = $id;
    }

    private function removable(string $ability, int $id): Employee
    {
        $employee = Employee::withArchived()->findOrFail($id);
        abort_unless(auth()->user()->can($ability, $employee), 403);

        return $employee;
    }
}
