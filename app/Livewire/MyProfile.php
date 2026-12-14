<?php

namespace App\Livewire;

use App\Models\Employee;
use Livewire\Component;

class MyProfile extends Component
{
    public function mount()
    {
        $employee = Employee::where('user_id', auth()->id())->first();

        if ($employee) {
            return $this->redirectRoute('employees.show', $employee, navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.my-profile');
    }
}
