<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class AccountSecurity extends Component
{
    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public bool $changed = false;

    public function changePassword(): void
    {
        $this->changed = false;

        $this->validate([
            'currentPassword' => ['required', 'current_password'],
            'newPassword' => ['required', 'same:newPasswordConfirmation', Password::min(8)->letters()->numbers(), 'different:currentPassword'],
            'newPasswordConfirmation' => 'required',
        ], [], [
            'currentPassword' => 'current password', 'newPassword' => 'new password',
            'newPasswordConfirmation' => 'password confirmation',
        ]);

        auth()->user()->update(['password' => $this->newPassword]);
        session()->regenerate();

        $this->reset('currentPassword', 'newPassword', 'newPasswordConfirmation');
        $this->changed = true;
    }

    public function render()
    {
        return view('livewire.account-security');
    }
}
