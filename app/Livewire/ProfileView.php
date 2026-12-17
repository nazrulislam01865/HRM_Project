<?php

namespace App\Livewire;

use App\Models\Employee;
use Livewire\Component;

class ProfileView extends Component
{
    use Concerns\ProfilePage;

    public Employee $employee;

    #[\Livewire\Attributes\Url]
    public string $tab = 'personal';

    public function mount(Employee $employee): void
    {
        abort_unless(auth()->user()->can('view', $employee), 403);
        $this->employee = $employee;
        if (! in_array($this->tab, ['personal', 'education', 'employment', 'documents', 'history', 'hrdocs'], true)) {
            $this->tab = 'personal';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['personal', 'education', 'employment', 'documents', 'history', 'hrdocs'], true)) {
            $this->tab = $tab;
        }
    }

    #[\Livewire\Attributes\Url(except: '')]
    public string $from = '';

    /** HR gives an employee added without a login their portal access. */
    public function invite(): void
    {
        abort_unless(auth()->user()->can('employees.manage'), 403);
        $employee = $this->employee->fresh();
        if (\App\Models\User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [strtolower((string) $employee->work_email)])->exists()) {
            session()->flash('status', 'Another login already uses '.$employee->work_email.'. Change the work email in “Edit work details” first.');

            return;
        }
        session()->flash('status', 'Invited '.$employee->display_name.' to the portal. '.app(\App\Services\EmployeeInvitation::class)->invite($employee));
        $this->employee = $employee->fresh();
        $this->redirectRoute('employees.show', $this->employee, navigate: true);
    }

    public function render()
    {
        return view('livewire.profile-view', [
            'back' => \App\Support\BackLink::for($this->from, ['employee' => $this->employee->id]),
            'profile' => $this->employee->profile,
            'sections' => config('profile.sections'),
        ] + $this->profilePageData($this->employee));
    }
}