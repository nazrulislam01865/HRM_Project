<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\RoleChange;
use App\Models\User;
use App\Services\AccessApprovals;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Configure role permissions: module → screen rows with Create / Read / Update / Delete, the data access scope,
 * special actions (export, approve, invite, sensitive data), and whether each row matches the role's default.
 * Only a Super Admin saves; the change waits for a second Super Admin unless they are the only one.
 */
class RolePermissions extends Component
{
    public Role $role;

    /** @var array<int, string> */
    public array $permissions = [];

    /** @var array<string, string> */
    public array $scopes = [];

    /** What the "Custom selection" scope covers. @var array{departments: array, offices: array, employees: array} */
    public array $custom = ['departments' => [], 'offices' => [], 'employees' => []];

    public string $name = '';

    public string $description = '';

    public int $rank = 30;

    public bool $isActive = true;

    public bool $protectDelete = false;

    public string $reason = '';

    public string $copyFrom = '';

    public string $bulkScope = '';

    public string $filter = '';

    public function mount(Role $role): void
    {
        $this->role = $role;
        $this->fill_();
    }

    private function fill_(): void
    {
        $role = $this->role->fresh() ?? $this->role;
        $this->role = $role;
        $this->permissions = $role->grants();
        $this->scopes = $this->withDefaultScopes($role->scopes ?? []);
        $this->custom = $this->customOf($role->custom_scope);
        $this->name = $role->name;
        $this->description = (string) $role->description;
        $this->rank = $role->rank;
        $this->isActive = $role->is_active;
        $this->protectDelete = $role->protect_delete;
        $this->reason = '';
    }

    /** @return array{departments: array, offices: array, employees: array} */
    private function customOf(?array $custom): array
    {
        $ids = fn (string $kind) => collect($custom[$kind] ?? [])->filter()->map(fn ($id) => (int) $id)->sort()->values()->all();

        return ['departments' => $ids('departments'), 'offices' => collect($custom['offices'] ?? [])->filter()->sort()->values()->all(), 'employees' => $ids('employees')];
    }

    /** May the signed-in user change this role now? */
    public function canEdit(): bool
    {
        return auth()->user()->isSuperAdmin() && ! $this->role->is_system && ! $this->pending();
    }

    public function pending(): ?RoleChange
    {
        return RoleChange::with('requester')->where('role_id', $this->role->id)->where('status', 'pending')->latest()->first();
    }

    public function updatedPermissions(): void
    {
        $this->permissions = Access::normalize($this->permissions);
    }

    /** Untick View and every other action of that screen goes too. */
    public function toggle(string $key): void
    {
        abort_unless($this->canEdit(), 403);
        [$branch, $action] = explode('.', $key, 2);
        if (in_array($key, $this->permissions, true)) {
            $this->permissions = array_values(array_filter($this->permissions, fn ($k) => $action === 'view' ? ! str_starts_with($k, $branch.'.') : $k !== $key));
        } else {
            $this->permissions = Access::normalize([...$this->permissions, $key]);
        }
    }

    /** Copy permissions from another role (not saved until Save). */
    public function updatedCopyFrom($value): void
    {
        abort_unless($this->canEdit(), 403);
        if ($from = Role::find((int) $value)) {
            $this->permissions = $from->grants();
            $this->scopes = $this->withDefaultScopes($from->scopes ?? []);
            session()->flash('notice', 'Copied from '.$from->name.'. Review and save to keep it.');
        }
        $this->copyFrom = '';
    }

    /** Set one data scope on every people-data screen. */
    public function updatedBulkScope($value): void
    {
        abort_unless($this->canEdit(), 403);
        if (isset(config('access.scopes')[$value])) {
            foreach ($this->scopes as $branch => $_) {
                $this->scopes[$branch] = $value;
            }
            session()->flash('notice', 'Every people-data screen now reaches: '.config('access.scopes')[$value].'. Save to keep it.');
        }
        $this->bulkScope = '';
    }

    public function resetToDefault(): void
    {
        abort_unless($this->canEdit(), 403);
        $d = $this->role->defaults();
        $this->permissions = Access::normalize($d['permissions']);
        $this->scopes = $this->withDefaultScopes($d['scopes']);
        session()->flash('notice', $d['from'] ? 'Back to '.$d['from'].'. Save to keep it.' : 'Cleared: this role has no default. Save to keep it.');
    }

    public function discard(): void
    {
        $this->fill_();
        $this->resetValidation();
    }

    #[RequiresPermission('roles.update')]
    public function save(AccessApprovals $approvals): void
    {
        $me = auth()->user();
        abort_unless($this->canEdit(), 403);
        $builtIn = $this->role->isBuiltIn();
        $this->validate([
            'name' => $builtIn ? [] : ['required', 'string', 'max:80', Rule::unique('roles', 'name')->where('company_id', $me->company_id)->ignore($this->role->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'rank' => $builtIn ? [] : [Rule::in([20, 30, 50, 90])],
            'permissions.*' => [Rule::in(Access::keys())],
            'scopes.*' => [Rule::in(array_keys(config('access.scopes')))],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], ['permissions.*' => 'permission', 'scopes.*' => 'data scope']);

        $custom = $this->customOf($this->custom);
        $usesCustom = in_array('custom', collect($this->scopes)->filter(fn ($v, $b) => in_array("$b.view", $this->permissions, true))->all(), true);
        if ($usesCustom && ! array_filter($custom)) {
            $this->addError('custom', 'Choose at least one department, office or person for the custom selection.');

            return;
        }
        $companyId = $me->company_id;
        if (Department::where('company_id', $companyId)->whereIn('id', $custom['departments'])->count() !== count($custom['departments'])
            || Employee::where('company_id', $companyId)->whereIn('id', $custom['employees'])->count() !== count($custom['employees'])) {
            $this->addError('custom', 'Part of this selection no longer exists. Choose it again.');

            return;
        }

        if (! $this->isDirty()) {
            session()->flash('notice', 'Nothing changed.');

            return;
        }
        if (! $this->isActive && User::where('role_id', $this->role->id)->exists()) {
            $this->addError('isActive', 'People have this as their main role. Move them to another role before switching it off.');

            return;
        }

        $permissions = Access::normalize($this->permissions);
        $after = [
            'permissions' => $permissions,
            'scopes' => collect($this->scopes)->filter(fn ($v, $b) => Access::isScoped($b) && in_array("$b.view", $permissions, true))->all(),
            'custom_scope' => $usesCustom ? $custom : null,
            'description' => trim($this->description) ?: null,
        ];
        if (! $builtIn) {
            $after += ['name' => trim($this->name), 'rank' => (int) $this->rank, 'is_active' => $this->isActive, 'protect_delete' => $this->protectDelete];
        }

        $change = $approvals->changeRole($this->role, $me, $after, $this->reason);
        $this->fill_();
        session()->flash('status', $change->status === 'applied'
            ? 'Saved. You are the only Super Admin, so the change applied at once and is flagged in the audit log for review.'
            : 'Sent for approval. Another Super Admin must approve it before it applies.');
    }

    public function withdraw(AccessApprovals $approvals): void
    {
        if ($change = $this->pending()) {
            $approvals->withdrawChange($change, auth()->user());
            $this->fill_();
            session()->flash('status', 'Change withdrawn.');
        }
    }

    /** @return array<string, string> every people-data branch with a reach (default: all employees) */
    private function withDefaultScopes(array $scopes): array
    {
        foreach (Access::branches() as $key => $branch) {
            if ($branch['scoped'] ?? false) {
                $scopes[$key] ??= 'all';
            }
        }

        return array_intersect_key($scopes, array_filter(Access::branches(), fn ($b) => $b['scoped'] ?? false));
    }

    /** Base role / Inherited / Modified (local) / Locked for one screen. */
    public function rowStatus(string $branch, array $defaults): string
    {
        if ($this->role->is_system) {
            return 'locked';
        }
        $mine = array_values(array_filter($this->permissions, fn ($k) => str_starts_with($k, $branch.'.')));
        $theirs = array_values(array_filter($defaults['permissions'], fn ($k) => str_starts_with($k, $branch.'.')));
        sort($mine);
        sort($theirs);
        $scopeSame = ! Access::isScoped($branch) || ! $mine || ($this->scopes[$branch] ?? 'all') === ($defaults['scopes'][$branch] ?? 'all');

        return match (true) {
            $mine !== $theirs || ! $scopeSame => 'modified',
            $this->role->isBuiltIn() => 'base',
            $defaults['from'] !== null => 'inherited',
            default => 'base',
        };
    }

    public function render()
    {
        $defaults = $this->role->defaults();
        $defaults['permissions'] = Access::normalize($defaults['permissions']);
        $lastChange = AuditLog::where('record_type', 'Role')->where('record_label', $this->role->name)->latest('created_at')->latest('id')->first();
        $modules = collect(Access::modules())->map(function ($m) {
            $m['branches'] = collect($m['branches'])->filter(fn ($b) => $this->filter === '' || str_contains(strtolower($b['label'].' '.$m['label']), strtolower($this->filter)))->all();

            return $m;
        })->filter(fn ($m) => $m['branches'])->all();

        return view('livewire.role-permissions', [
            'modules' => $modules,
            'actionLabels' => config('access.actions'),
            'scopeLabels' => config('access.scopes'),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'offices' => Employee::whereNotNull('office_city')->distinct()->orderBy('office_city')->pluck('office_city'),
            'people' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'crud' => ['create' => 'Create', 'view' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
            'defaults' => $defaults,
            'canEdit' => $this->canEdit(),
            'pending' => $this->pending(),
            'otherRoles' => Role::where('id', '!=', $this->role->id)->orderByDesc('rank')->orderBy('name')->get(),
            'lastChange' => $lastChange,
            'dirty' => $this->isDirty(),
            'sole' => app(AccessApprovals::class)->soleSuperAdmin(auth()->user()),
            'approvers' => app(AccessApprovals::class)->approversFor(auth()->user())->where('is_active', true)->pluck('name'),
        ]);
    }

    private function isDirty(): bool
    {
        $now = $this->permissions;
        $was = $this->role->grants();
        sort($now);
        sort($was);

        return $now !== $was || $this->scopes != $this->withDefaultScopes($this->role->scopes ?? [])
            || $this->customOf($this->custom) !== $this->customOf($this->role->custom_scope)
            || $this->name !== $this->role->name || $this->description !== (string) $this->role->description
            || (int) $this->rank !== $this->role->rank || $this->isActive !== $this->role->is_active || $this->protectDelete !== $this->role->protect_delete;
    }
}
