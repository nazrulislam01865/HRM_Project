<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The role matrix: pick a role, tick what it may do on each menu (branch), and for
 * people-data branches choose how far it reaches. Rules:
 * - Super Admin is locked to everything.
 * - You only edit roles ranked below you, and only grant keys you hold yourself.
 * - Protected keys (deletes, sensitive data, access control) only a Super Admin grants.
 */
class RoleManager extends Component
{
    #[Url(as: 'role')]
    public ?int $roleId = null;

    #[Url(as: 'view', except: 'edit')]
    public string $mode = 'edit';

    public bool $creating = false;

    public string $preset = '';

    public string $name = '';

    public int $rank = 30;

    /** @var array<int, string> */
    public array $permissions = [];

    /** @var array<string, string> branch => scope */
    public array $scopes = [];

    public function mount(): void
    {
        $this->load($this->roleId ? Role::find($this->roleId) : null);
    }

    public function select(int $id): void
    {
        $this->creating = false;
        $this->mode = 'edit';
        $this->load(Role::findOrFail($id));
        $this->resetValidation();
    }

    public function setMode(string $mode): void
    {
        $this->mode = $mode === 'compare' ? 'compare' : 'edit';
    }

    #[RequiresPermission('roles.create')]
    public function startCreate(): void
    {
        $this->creating = true;
        $this->mode = 'edit';
        $this->roleId = null;
        $this->preset = '';
        $this->name = '';
        $this->rank = in_array(30, array_keys($this->rankChoices()), true) ? 30 : (array_key_last($this->rankChoices()) ?? 20);
        $this->permissions = [];
        $this->scopes = $this->withDefaultScopes([]);
        $this->resetValidation();
    }

    /** Start a new role from a ready-made preset (e.g. Line Manager) or a copy of an existing role. */
    public function updatedPreset(string $value): void
    {
        if (! $this->creating) {
            return;
        }
        if (str_starts_with($value, 'role:') && ($from = Role::find((int) substr($value, 5)))) {
            $this->permissions = $from->is_system ? Access::keys() : $from->permissions;
            $this->scopes = $this->withDefaultScopes($from->scopes ?? []);
            $this->name = $from->name.' (copy)';
        } elseif ($def = config('access.presets')[$value] ?? null) {
            $this->permissions = Access::normalize($def['permissions']);
            $this->scopes = $this->withDefaultScopes($def['scopes'] ?? []);
            $this->rank = isset($this->rankChoices()[$def['rank']]) ? $def['rank'] : $this->rank;
            $this->name = $def['name'];
        }
        $this->permissions = array_values(array_filter($this->permissions, fn ($k) => $this->grantable($k)));
    }

    #[RequiresPermission('roles.create', 'roles.update')]
    public function save(): void
    {
        $me = auth()->user();
        $role = $this->creating ? null : Role::find($this->roleId);
        abort_unless($this->creating ? $me->can('roles.create') : ($role && $me->can('roles.update') && $this->editable($role)), 403);

        $builtIn = $role?->isBuiltIn() ?? false;
        $this->validate([
            'name' => $builtIn ? [] : ['required', 'string', 'max:80',
                Rule::unique('roles', 'name')->where('company_id', $me->company_id)->ignore($role?->id)],
            'rank' => $builtIn ? [] : ['integer', Rule::in(array_keys($this->rankChoices()))],
            'permissions' => 'array',
            'permissions.*' => [Rule::in(Access::keys())],
            'scopes.*' => [Rule::in(array_keys(config('access.scopes')))],
        ], [], ['permissions.*' => 'permission', 'scopes.*' => 'reach']);

        // Keys you may not grant keep whatever the role already had.
        $before = $role?->permissions ?? [];
        $kept = array_filter($before, fn ($k) => ! $this->grantable($k));
        $chosen = array_filter($this->permissions, fn ($k) => $this->grantable($k));
        $permissions = Access::normalize([...$kept, ...$chosen]);
        $scopes = collect($this->scopes)->only(collect(Access::branches())->filter(fn ($b) => $b['scoped'] ?? false)->keys())
            ->filter(fn ($v, $branch) => in_array("$branch.view", $permissions, true))->all();

        $data = ['permissions' => $permissions, 'scopes' => $scopes ?: null];
        if (! $builtIn) {
            $data += ['name' => trim($this->name), 'rank' => $this->rank];
        }
        $beforeScopes = $role?->scopes ?? [];
        $role ? $role->update($data) : $role = Role::create($data);

        $added = array_values(array_diff($permissions, $before));
        $removed = array_values(array_diff($before, $permissions));
        $scopeChanges = collect($scopes + $beforeScopes)->keys()
            ->filter(fn ($b) => ($scopes[$b] ?? null) !== ($beforeScopes[$b] ?? null))
            ->mapWithKeys(fn ($b) => [$b => ['from' => $beforeScopes[$b] ?? '—', 'to' => $scopes[$b] ?? '—']])->all();
        AuditLog::record($this->creating ? 'Role created' : 'Role access updated', 'Role', $role->name, array_filter([
            'permissions added' => $added, 'permissions removed' => $removed, 'reach' => $scopeChanges,
        ]));

        $this->creating = false;
        $this->load($role->fresh());
        session()->flash('status', $role->name.' saved: '.count($added).' added, '.count($removed).' removed.');
    }

    #[RequiresPermission('roles.delete')]
    public function delete(int $id): void
    {
        $role = Role::findOrFail($id);
        if ($role->isBuiltIn() || ! $this->editable($role)) {
            session()->flash('error', 'Built-in roles cannot be deleted.');

            return;
        }
        if (User::where('role_id', $role->id)->exists()) {
            session()->flash('error', 'Move everyone off “'.$role->name.'” before deleting it.');

            return;
        }
        AuditLog::record('Role deleted', 'Role', $role->name);
        $role->delete();
        $this->load(null);
    }

    /** May the signed-in user change this role at all? */
    public function editable(Role $role): bool
    {
        $me = auth()->user();

        return ! $role->is_system && $role->rank < $me->rank() && $role->id !== $me->role_id;
    }

    /** May the signed-in user switch this key on or off? */
    public function grantable(string $key): bool
    {
        $me = auth()->user();

        return $me->isSuperAdmin() || ($me->hasPermission($key) && ! Access::isProtected($key));
    }

    /** @return array<int, string> rank => label, all below the signed-in user */
    public function rankChoices(): array
    {
        $all = [20 => 'Staff level', 30 => 'Manager level', 50 => 'Admin level', 90 => 'Senior admin level'];

        return array_filter($all, fn ($label, $rank) => $rank < auth()->user()->rank(), ARRAY_FILTER_USE_BOTH);
    }

    private function load(?Role $role): void
    {
        $role ??= Role::orderByDesc('rank')->orderBy('name')->first();
        $this->roleId = $role?->id;
        $this->name = $role?->name ?? '';
        $this->rank = $role?->rank ?? 30;
        $this->permissions = $role ? ($role->is_system ? Access::keys() : $role->permissions) : [];
        $this->scopes = $this->withDefaultScopes($role?->scopes ?? []);
    }

    /** @return array<string, string> every people-data branch with a reach (default: all employees) */
    private function withDefaultScopes(array $scopes): array
    {
        foreach (Access::branches() as $key => $branch) {
            if ($branch['scoped'] ?? false) {
                $scopes[$key] ??= 'all';
            }
        }

        return $scopes;
    }

    /** Ticking an action also ticks View for that menu. */
    public function updatedPermissions(): void
    {
        $this->permissions = Access::normalize($this->permissions);
    }

    public function render()
    {
        $roles = Role::withCount('users')->orderByDesc('rank')->orderBy('name')->get();
        $role = $this->creating ? null : $roles->firstWhere('id', $this->roleId);
        $me = auth()->user();

        return view('livewire.role-manager', [
            'roles' => $roles,
            'role' => $role,
            'modules' => Access::modules(),
            'actionLabels' => config('access.actions'),
            'scopeLabels' => config('access.scopes'),
            'presets' => config('access.presets'),
            'canEdit' => $this->creating ? $me->can('roles.create') : ($role && $me->can('roles.update') && $this->editable($role)),
            'lockReason' => match (true) {
                $this->creating || ! $role => null,
                $role->is_system => 'Super Admin always has full access. It cannot be changed.',
                ! $me->can('roles.update') => 'You can view roles. Only a Super Admin can change them.',
                $role->id === $me->role_id => 'You cannot change your own role.',
                $role->rank >= $me->rank() => 'Only someone ranked above this role can change it.',
                default => null,
            },
        ]);
    }
}
