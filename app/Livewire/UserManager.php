<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\RequiresPermission;
use Livewire\Component;

/**
 * Accounts and their roles. Ranks decide who manages whom: a Super Admin appoints Admins,
 * an Admin manages employee accounts, and nobody changes their own role or anyone ranked
 * at or above them. The last active Super Admin can never be demoted or deactivated.
 */
class UserManager extends Component
{
    public string $search = '';

    #[RequiresPermission('users.update')]
    public function changeRole(int $userId, $roleId): void
    {
        $user = User::where('company_id', auth()->user()->company_id)->findOrFail($userId);
        $role = Role::findOrFail((int) $roleId);

        if ($error = $this->refusal($user) ?? (! $this->assignable($role) ? 'You cannot give the '.$role->name.' role.' : null)
            ?? ($user->isSuperAdmin() && ! $role->is_system && $this->lastSuperAdmin($user) ? 'There must always be at least one active Super Admin.' : null)) {
            session()->flash('error', $error);

            return;
        }
        $old = $user->role?->name;
        $user->forceFill(['role_id' => $role->id])->save();
        AuditLog::record('User role changed', 'User', $user->email, ['role' => ['from' => $old, 'to' => $role->name]]);
        session()->flash('status', $user->name.' is now '.$role->name.'.');
    }

    #[RequiresPermission('users.update')]
    public function toggleActive(int $userId): void
    {
        $user = User::where('company_id', auth()->user()->company_id)->findOrFail($userId);

        if ($error = $this->refusal($user) ?? ($user->is_active && $user->isSuperAdmin() && $this->lastSuperAdmin($user) ? 'There must always be at least one active Super Admin.' : null)) {
            session()->flash('error', $error);

            return;
        }
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        AuditLog::record($user->is_active ? 'User reactivated' : 'User deactivated', 'User', $user->email);
        session()->flash('status', $user->name.($user->is_active ? ' can sign in again.' : ' can no longer sign in.'));
    }

    /** Why the signed-in user may not manage $user, or null if they may. */
    public function refusal(User $user): ?string
    {
        $me = auth()->user();

        return match (true) {
            $user->id === $me->id => 'You cannot change your own account here.',
            ! $me->isSuperAdmin() && $user->rank() >= $me->rank() => 'Only someone ranked above '.$user->name.' can change this account.',
            default => null,
        };
    }

    /** Roles the signed-in user may hand out: below their own rank (a Super Admin may appoint another). */
    public function assignable(Role $role): bool
    {
        $me = auth()->user();

        return $me->isSuperAdmin() || (! $role->is_system && $role->rank < $me->rank());
    }

    private function lastSuperAdmin(User $user): bool
    {
        return ! User::where('company_id', $user->company_id)->where('id', '!=', $user->id)->where('is_active', true)
            ->whereIn('role_id', Role::where('is_system', true)->select('id'))->exists();
    }

    public function render()
    {
        $users = User::with('role')->where('company_id', auth()->user()->company_id)
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$this->search}%")->orWhere('email', 'ilike', "%{$this->search}%")))
            ->orderBy('name')->get();
        $roles = Role::orderByDesc('rank')->orderBy('name')->get();

        return view('livewire.user-manager', ['users' => $users, 'roles' => $roles, 'assignableRoles' => $roles->filter(fn ($r) => $this->assignable($r))]);
    }
}
