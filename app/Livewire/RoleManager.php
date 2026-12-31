<?php

namespace App\Livewire;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessControl;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The list of roles; a new role starts empty or as a copy of another one. */
class RoleManager extends Component
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'new', except: false)]
    public bool $panel = false;

    public string $name = '';

    public string $description = '';

    public string $copyFrom = '';

    public bool $isActive = true;

    public function mount(): void
    {
        $this->panel = $this->panel && auth()->user()->isSuperAdmin();
    }

    #[RequiresPermission('roles.create')]
    public function openCreate(?int $copyFrom = null): void
    {
        $from = $copyFrom ? Role::where('is_system', false)->findOrFail($copyFrom) : null;
        $this->resetValidation();
        $this->name = $from ? $from->name.' (copy)' : '';
        $this->description = $from->description ?? '';
        $this->copyFrom = (string) ($from->id ?? '');
        $this->isActive = true;
        $this->panel = true;
    }

    public function closePanel(): void
    {
        $this->panel = false;
    }

    #[RequiresPermission('roles.create')]
    public function createRole(AccessControl $access)
    {
        $company = auth()->user()->company_id;
        $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->where('company_id', $company)],
            'description' => ['nullable', 'string', 'max:255'],
            'copyFrom' => ['nullable', Rule::exists('roles', 'id')->where('company_id', $company)->where('is_system', false)],
        ], [], ['name' => 'role name', 'copyFrom' => 'role to copy']);
        $from = $this->copyFrom ? Role::findOrFail((int) $this->copyFrom) : null;
        $role = $access->saveRole(null, ['name' => trim($this->name), 'description' => trim($this->description) ?: null, 'is_active' => $this->isActive]
            + ($from?->configuration() ?? ['grants' => [], 'fields' => []]), auth()->user(), $from);
        session()->flash('status', $role->name.' created. Choose what it may do.');

        return $this->redirectRoute('roles.permissions', $role, navigate: true);
    }

    public function render()
    {
        $people = User::where('company_id', auth()->user()->company_id)->whereNotNull('role_id')->pluck('role_id', 'id')->map(fn ($id) => [$id]);
        foreach (UserRole::inEffect()->get(['user_id', 'role_id']) as $a) {
            $people[$a->user_id] = array_unique([...($people[$a->user_id] ?? []), $a->role_id]);
        }

        return view('livewire.role-manager', [
            'roles' => Role::when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$this->search}%")->orWhere('description', 'ilike', "%{$this->search}%")))->orderByDesc('rank')->orderBy('name')->get(),
            'assigned' => $people->flatten()->countBy(), 'total' => count(Access::catalog()),
            'canManage' => auth()->user()->isSuperAdmin(),
            'copyable' => $this->panel ? Role::where('is_system', false)->orderBy('name')->pluck('name', 'id') : [],
        ]);
    }
}
