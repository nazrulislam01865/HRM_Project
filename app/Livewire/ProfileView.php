<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeInvitation;
use App\Support\Access;
use App\Support\BackLink;
use App\Support\RequiresPermission;
use Livewire\Attributes\Url;
use Livewire\Component;

class ProfileView extends Component
{
    use Concerns\ProfilePage;
    use Concerns\RemovesEmployees;

    public Employee $employee;

    #[Url]
    public string $tab = 'personal';

    public function mount(Employee $employee): void
    {
        abort_unless(auth()->user()->can('view', $employee), 403);
        $this->employee = $employee;
        if (! in_array($this->tab, ['personal', 'education', 'employment', 'documents', 'history', 'hrdocs'], true) || ($this->tab === 'hrdocs' && ! $employee->receivesHrDocuments())) {
            $this->tab = 'personal';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['personal', 'education', 'employment', 'documents', 'history', 'hrdocs'], true) && ($tab !== 'hrdocs' || $this->employee->receivesHrDocuments())) {
            $this->tab = $tab;
        }
    }

    #[Url(except: '')]
    public string $from = '';

    /** HR gives an employee added without a login their portal access. */
    #[RequiresPermission('add_employee.invite')]
    public function invite(): void
    {
        $employee = $this->employee->fresh();
        if (User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [strtolower((string) $employee->work_email)])->exists()) {
            session()->flash('status', 'Another login already uses '.$employee->work_email.'. Change the work email in “Edit work details” first.');

            return;
        }
        session()->flash('status', 'Invited '.$employee->display_name.' to the portal. '.app(EmployeeInvitation::class)->invite($employee));
        $this->employee = $employee->fresh();
        $this->redirectRoute('employees.show', $this->employee, navigate: true);
    }

    /** Back to the profile after archive or restore; to the directory once the record is gone. */
    protected function afterRemoval(): void
    {
        Employee::withArchived()->whereKey($this->employee->id)->exists()
            ? $this->redirectRoute('employees.show', $this->employee, navigate: true)
            : $this->redirectRoute('employees', navigate: true);
    }

    public function render()
    {
        return view('livewire.profile-view', [
            'back' => BackLink::for($this->from, ['employee' => $this->employee->id]),
            'profile' => $this->employee->profile,
            // Groups of fields this viewer may see (their role's field access).
            'sees' => $sees = fn (string $group) => Access::seesFields(auth()->user(), $this->employee, $group),
            'sections' => collect(config('profile.sections'))->map(fn ($fields) => array_filter($fields, fn ($key) => ($g = Access::fieldGroup($key)) === null || $sees($g), ARRAY_FILTER_USE_KEY))->filter()->all(),
        ] + $this->removalData() + $this->profilePageData($this->employee));
    }
}
