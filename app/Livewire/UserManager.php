<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Component;

class UserManager extends Component
{
    public string $search = '';

    public function changeRole(int $userId, $roleId): void
    {
        $companyId = auth()->user()->company_id;
        $user = User::where('company_id', $companyId)->findOrFail($userId);
        $role = Role::findOrFail((int) $roleId);

        if ($user->id === auth()->id()) {
            session()->flash('error', 'You cannot change your own role.');

            return;
        }
        $old = $user->role?->name;
        $user->forceFill(['role_id' => $role->id])->save();
        AuditLog::record('User role changed', 'User', $user->email, ['role' => ['from' => $old, 'to' => $role->name]]);
        session()->flash('status', $user->name.' is now '.$role->name.'.');
    }

    public function toggleActive(int $userId): void
    {
        $user = User::where('company_id', auth()->user()->company_id)->findOrFail($userId);

        if ($user->id === auth()->id()) {
            session()->flash('error', 'You cannot deactivate your own account.');

            return;
        }
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        AuditLog::record($user->is_active ? 'User reactivated' : 'User deactivated', 'User', $user->email);
        session()->flash('status', $user->name.($user->is_active ? ' can sign in again.' : ' can no longer sign in.'));
    }

    public function render()
    {
        $users = User::with('role')->where('company_id', auth()->user()->company_id)
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$this->search}%")->orWhere('email', 'ilike', "%{$this->search}%")))
            ->orderBy('name')->get();

        return view('livewire.user-manager', ['users' => $users, 'roles' => Role::orderBy('name')->get()]);
    }
}
