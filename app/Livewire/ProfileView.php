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

    public function render()
    {
        return view('livewire.profile-view', [
            'back' => \App\Support\BackLink::for($this->from, ['employee' => $this->employee->id]),
            'profile' => $this->employee->profile,
            'sections' => config('profile.sections'),
        ] + $this->profilePageData($this->employee));
    }
}