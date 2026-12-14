<?php

namespace App\Livewire;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Component;

class RoleManager extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    /** @var array<int, string> */
    public array $permissions = [];

    public function edit(int $id): void
    {
        $role = Role::findOrFail($id);
        $this->editingId = $role->id;
        $this->name = $role->name;
        $this->permissions = $role->permissions;
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'name', 'permissions');
        $this->resetValidation();
    }

    public function save(): void
    {
        $companyId = auth()->user()->company_id;
        $role = $this->editingId ? Role::findOrFail($this->editingId) : null;

        $this->validate([
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('roles', 'name')->where('company_id', $companyId)->ignore($role?->id),
            ],
            'permissions' => 'array',
            'permissions.*' => [Rule::in(array_keys(config('permissions')))],
        ]);

        if ($role?->is_system) {
            // System roles keep their name and full access.
            $this->addError('name', 'System roles cannot be changed.');

            return;
        }

        $data = ['name' => trim($this->name), 'permissions' => array_values($this->permissions)];
        $before = $role?->permissions ?? [];
        $role ? $role->update($data) : $role = Role::create($data);
        \App\Models\AuditLog::record($this->editingId ? 'Role updated' : 'Role created', 'Role', $role->name, [
            'permissions added' => array_values(array_diff($data['permissions'], $before)),
            'permissions removed' => array_values(array_diff($before, $data['permissions'])),
        ]);
        $this->cancel();
    }

    public function delete(int $id): void
    {
        $role = Role::findOrFail($id);

        if ($role->is_system) {
            $this->addError('name', 'System roles cannot be deleted.');

            return;
        }
        if (User::where('role_id', $role->id)->exists()) {
            $this->addError('name', 'Role is assigned to users and cannot be deleted.');

            return;
        }
        \App\Models\AuditLog::record('Role deleted', 'Role', $role->name);
        $role->delete();
    }

    public function render()
    {
        return view('livewire.role-manager', [
            'roles' => Role::orderBy('name')->get(),
            'allPermissions' => config('permissions'),
        ]);
    }
}
