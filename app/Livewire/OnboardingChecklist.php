<?php

namespace App\Livewire;

use App\Models\Employee;
use Livewire\Component;

class OnboardingChecklist extends Component
{
    public function render()
    {
        return view('livewire.onboarding-checklist', [
            'employees' => Employee::with('profile')->orderBy('employee_code')->get(),
        ]);
    }
}
