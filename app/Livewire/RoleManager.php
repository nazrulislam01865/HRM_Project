<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\RoleChange;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessApprovals;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Role management: every role with its type, reach, inheritance, users and sensitive access, plus the
 * Create role panel. Only a Super Admin creates, configures or deletes roles; others may look.
 * Permissions themselves are set on the permission matrix (RolePermissions).
 */
class RoleManager extends Component
{
    #[Url(as: 'view', except: 'list')]
    public string $mode = 'list';

    #[Url(except: '')]
    public string $search = '';

    public bool $panel = false;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public ?int $parentId = null;

    public string $defaultScope = 'all';

    public int $rank = 30;

    /** @var array<int, string> sensitive keys switched on */
    public array $sensitive = [];

    public bool $protectDelete = false;

    public bool $isActive = true;

    public function setMode(string $mode): void
    {
        $this->mode = $mode === 'compare' ? 'compare' : 'list';
    }

    #[RequiresPermission('roles.create')]
    public function openCreate(): void
    {
        $this->reset(['name', 'code', 'codeEdited', 'description', 'parentId', 'sensitive', 'protectDelete']);
        $this->defaultScope = 'all';
        $this->rank = 30;
        $this->isActive = true;
        $this->resetValidation();
        $this->panel = true;
    }

    public function closePanel(): void
    {
        $this->panel = false;
    }

    /** Copying another role starts from its reach and sensitive switches. */
    public function updatedParentId($value): void
    {
        $parent = $value ? Role::find((int) $value) : null;
        if ($parent) {
            $this->sensitive = $parent->sensitiveKeys();
            $this->defaultScope = $parent->widestScope() ?? 'all';
            $this->rank = min($parent->is_system ? 90 : $parent->rank, 90);
            $this->description = $this->description ?: 'Based on '.$parent->name.'.';
        }
    }

    /** The code follows the name until someone types their own. */
    public bool $codeEdited = false;

    public function updatedName(string $value): void
    {
        if (! $this->codeEdited) {
            $this->code = trim($value) === '' ? '' : Role::uniqueCode($value, auth()->user()->company_id);
        }
    }

    public function updatedCode(): void
    {
        $this->codeEdited = true;
    }

    #[RequiresPermission('roles.create')]
    public function create()
    {
        $me = auth()->user();
        abort_unless($me->isSuperAdmin(), 403);
        $this->code = strtoupper(trim($this->code));
        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->where('company_id', $me->company_id)],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('roles', 'code')->where('company_id', $me->company_id)],
            'description' => ['nullable', 'string', 'max:500'],
            'parentId' => ['nullable', Rule::exists('roles', 'id')->where('company_id', $me->company_id)],
            'defaultScope' => [Rule::in(array_diff(array_keys(config('access.scopes')), ['custom']))],
            'rank' => [Rule::in([20, 30, 50, 90])],
            'sensitive.*' => [Rule::in(array_keys(config('access.sensitive')))],
        ], ['code.regex' => 'Use capital letters, numbers and underscores, starting with a letter (e.g. HR_MANAGER).'], ['parentId' => 'role to copy']);

        $parent = $this->parentId ? Role::find($this->parentId) : null;
        $permissions = collect($parent?->grants() ?? [])->reject(fn ($k) => Access::isSensitive($k))->merge($this->sensitive)->all();
        $scopes = collect(Access::branches())->filter(fn ($b) => $b['scoped'] ?? false)->map(fn () => $this->defaultScope)->all();

        $role = Role::create([
            'name' => trim($this->name), 'code' => $this->code, 'description' => trim($this->description) ?: null,
            'parent_id' => $parent?->id, 'rank' => $this->rank, 'permissions' => $permissions, 'scopes' => $scopes,
            'protect_delete' => $this->protectDelete, 'is_active' => $this->isActive,
        ]);
        AuditLog::record('Role created', 'Role', $role->name, array_filter([
            'code' => $role->code, 'copied from' => $parent?->name, 'default reach' => config('access.scopes')[$this->defaultScope],
            'sensitive data' => array_map(fn ($k) => config('access.sensitive')[$k], $this->sensitive),
        ]));
        session()->flash('status', $role->name.' created. Now choose what it may do.');

        return $this->redirectRoute('roles.permissions', $role, navigate: true);
    }

    #[RequiresPermission('roles.delete')]
    public function delete(int $id): void
    {
        abort_unless(auth()->user()->isSuperAdmin(), 403);
        $role = Role::findOrFail($id);
        if ($error = $this->deleteRefusal($role)) {
            session()->flash('error', $error);

            return;
        }
        AuditLog::record('Role deleted', 'Role', $role->name, ['code' => $role->code]);
        $role->delete();
        session()->flash('status', $role->name.' deleted.');
    }

    /** Why a role cannot be deleted, or null. Shown as the Delete button's tooltip too. */
    public function deleteRefusal(Role $role): ?string
    {
        return match (true) {
            $role->isBuiltIn() => 'System role: it cannot be deleted.',
            $role->protect_delete => 'Deletion is switched off for this role. Turn it off on the role first.',
            User::where('role_id', $role->id)->exists() || UserRole::where('role_id', $role->id)->whereIn('status', ['active', 'pending'])->exists() => 'People still have this role. Move them to another role first.',
            default => null,
        };
    }

    public function render()
    {
        $me = auth()->user();
        $roles = Role::with('parent')->withCount('users')
            ->withCount(['assignments as extra_count' => fn ($q) => $q->inEffect()])
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$this->search}%")->orWhere('code', 'ilike', "%{$this->search}%")))
            ->orderByDesc('rank')->orderBy('name')->get();
        $all = $this->search ? Role::orderByDesc('rank')->orderBy('name')->get() : $roles;
        $pendingChanges = RoleChange::where('status', 'pending')->pluck('role_id')->all();

        return view('livewire.role-manager', [
            'roles' => $roles,
            'allRoles' => $all,
            'pendingChanges' => $pendingChanges,
            'modules' => Access::modules(),
            'scopeLabels' => config('access.scopes'),
            'sensitiveLabels' => config('access.sensitive'),
            'canManage' => $me->isSuperAdmin(),
            'canGive' => fn ($role) => app(AccessApprovals::class)->canGive($me, $role),
            'stats' => [
                'roles' => Role::count(),
                'active' => Role::where('is_active', true)->count(),
                'people' => User::where('company_id', $me->company_id)->where('is_active', true)->count(),
                'locked' => Role::where(fn ($q) => $q->where('protect_delete', true)->orWhere('is_system', true))->count(),
                'pending' => UserRole::where('status', 'pending')->count(),
                'expiring' => UserRole::inEffect()->where('kind', 'temporary')->whereDate('ends_on', '<=', today()->addDays(7))->count(),
            ],
        ]);
    }
}
