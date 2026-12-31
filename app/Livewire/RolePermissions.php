<?php

namespace App\Livewire;

use App\Livewire\Concerns\PicksScope;
use App\Models\Employee;
use App\Models\Role;
use App\Models\RoleVersion;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessControl;
use App\Support\Access;
use App\Support\AccessReport;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One role: its actions with a data scope each, the employee information it sees, who has it, and its versions. */
class RolePermissions extends Component
{
    use PicksScope;

    public Role $role;

    #[Url(except: 'permissions')]
    public string $tab = 'permissions';

    public string $module = '';

    public string $search = '';

    /** @var array<string, array{scope: string, custom?: array}> action => scope; the draft until it is saved */
    public array $grants = [];

    /** @var array<string, array{view: bool, edit: bool, self: bool}> */
    public array $fields = [];

    public string $name = '';

    public string $description = '';

    public bool $isActive = true;

    /** The open drawer: guide, scopes (of $item), preview or version. */
    public string $drawer = '';

    public string $item = '';

    public array $custom = ['departments' => [], 'offices' => [], 'employees' => []];

    public string $customScope = '';

    public ?int $versionId = null;

    public ?int $asUser = null;

    public ?int $target = null;

    public string $previewModule = '';

    public string $previewSearch = '';

    public const TABS = ['permissions' => 'Permissions', 'fields' => 'Employee Information Access', 'users' => 'Assigned users', 'settings' => 'Role settings', 'versions' => 'Version history'];

    public function mount(Role $role): void
    {
        $this->role = $role;
        $this->module = array_key_first(config('access_catalog'));
        $this->load();
    }

    private function load(): void
    {
        ['grants' => $this->grants, 'fields' => $this->fields] = $this->role->configuration();
        [$this->name, $this->description, $this->isActive] = [$this->role->name, (string) $this->role->description, $this->role->is_active];
    }

    public function canEdit(): bool
    {
        return auth()->user()->isSuperAdmin() && ! $this->role->is_system;
    }

    private function ensureEditable(): void
    {
        abort_unless($this->canEdit(), 403);
    }

    /** Tick or untick one action. A new one starts at the scope of its row, else at "Self only". */
    public function toggle(string $key): void
    {
        $this->ensureEditable();
        abort_unless(isset(Access::catalog()[$key]), 404);
        if (isset($this->grants[$key])) {
            unset($this->grants[$key]);

            return;
        }
        $row = $this->rowGrants(Access::catalog()[$key]['item']);
        $same = count(array_unique(array_map('json_encode', $row))) === 1;
        $this->grants[$key] = $same ? reset($row) : ['scope' => 'own', 'custom' => []];
    }

    /** @return array<string, array> the ticked actions of an item */
    private function rowGrants(string $item): array
    {
        return array_filter($this->grants, fn ($g, $k) => (Access::catalog()[$k]['item'] ?? null) === $item, ARRAY_FILTER_USE_BOTH);
    }

    /** One scope for every ticked action of the row. A scope that needs a list opens the drawer first. */
    public function applyScope(string $item, string $scope): void
    {
        $this->ensureEditable();
        abort_unless(isset(config('access.scopes')[$scope]), 422);
        if (in_array($scope, Access::PICKED, true)) {
            $this->openScopes($item, $scope);

            return;
        }
        foreach (array_keys($this->rowGrants($item)) as $key) {
            $this->grants[$key] = ['scope' => $scope, 'custom' => []];
        }
    }

    public function openScopes(string $item, string $scope = ''): void
    {
        $this->item = $item;
        $this->customScope = $scope;
        $held = collect($this->rowGrants($item))->first(fn ($g) => $g['scope'] === $scope);
        $this->custom = ($held['custom'] ?? []) + ['departments' => [], 'offices' => [], 'employees' => []];
        $this->resetValidation();
        $this->drawer = 'scopes';
    }

    /** Give the chosen list to the row, or to one action of it. */
    public function applyPicked(?string $only = null): void
    {
        $this->ensureEditable();
        if ($this->isIncomplete($this->customScope, $this->custom)) {
            $this->addError('custom', 'Choose at least one entry.');

            return;
        }
        $rows = array_keys($this->rowGrants($this->item));
        foreach ($only ? array_intersect($rows, [$only]) : $rows as $key) {
            $this->grants[$key] = ['scope' => $this->customScope, 'custom' => $this->cleanCustom($this->customScope, $this->custom)];
        }
        $this->customScope = '';
    }

    public function applyActionScope(string $key, string $scope): void
    {
        $this->ensureEditable();
        abort_unless(isset($this->grants[$key], config('access.scopes')[$scope]), 422);
        if (in_array($scope, Access::PICKED, true)) {
            $list = $this->cleanCustom($scope, $this->custom);
            if (! $list) {
                $this->customScope = $scope;
                $this->addError('custom', 'Choose at least one entry, then select this scope again.');

                return;
            }
            $this->grants[$key] = ['scope' => $scope, 'custom' => $list];

            return;
        }
        $this->grants[$key] = ['scope' => $scope, 'custom' => []];
    }

    /** $what: view, edit or self (only their own record). Editing needs viewing. */
    public function toggleField(string $field, string $what): void
    {
        $this->ensureEditable();
        $def = config("access.fields.$field");
        abort_if(! $def || ! in_array($what, ['view', 'edit', 'self'], true) || ($what === 'edit' && ($def['read_only'] ?? false)), 422);
        $now = ($this->fields[$field] ?? []) + ['view' => false, 'edit' => false, 'self' => false];
        $now[$what] = ! $now[$what];
        if ($what === 'edit' && $now['edit']) {
            $now['view'] = true;
        }
        if ($what === 'view' && ! $now['view']) {
            $now['edit'] = false;
        }
        $this->fields[$field] = $now;
    }

    public function openDrawer(string $drawer, ?int $id = null): void
    {
        abort_unless(in_array($drawer, ['guide', 'preview', 'version'], true), 404);
        $this->versionId = $id;
        $this->drawer = $drawer;
    }

    public function closeDrawer(): void
    {
        $this->drawer = '';
        $this->customScope = '';
    }

    #[RequiresPermission('roles.update')]
    public function save(AccessControl $access): void
    {
        $this->ensureEditable();
        $rename = ! $this->role->isBuiltIn();
        try {
            $this->validate([
                'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->where('company_id', $this->role->company_id)->ignore($this->role->id)],
                'description' => ['nullable', 'string', 'max:255'],
            ], [], ['name' => 'role name']);
        } catch (ValidationException $e) {
            $this->tab = 'settings';
            throw $e;
        }
        $data = ['name' => $rename ? trim($this->name) : $this->role->name, 'description' => trim($this->description) ?: null, 'is_active' => $this->isActive, 'grants' => $this->grants, 'fields' => $this->fields];
        $this->role = $access->saveRole($this->role, $data, auth()->user());
        $this->load();
        session()->flash('status', 'Role saved as version '.$this->role->version.'. It applies at once to everyone who has it.');
    }

    /** @return array<string, array<string, array{label: string, actions: array<string, string>}>> group => item => its actions */
    private function table(): array
    {
        $find = mb_strtolower(trim($this->search));
        $out = [];
        foreach (Access::catalog() as $key => $c) {
            // A search looks through every module.
            if ($find === '' ? $c['module'] === $this->module : str_contains(mb_strtolower($c['label']), $find)) {
                $out[$c['group']][$c['item']]['label'] = $c['label'];
                $out[$c['group']][$c['item']]['actions'][$c['action']] = $key;
            }
        }

        return $out;
    }

    public function render()
    {
        $company = auth()->user()->company_id;
        $before = $this->role->configuration();
        $catalog = Access::catalog();
        $as = $this->asUser ? User::where('company_id', $company)->find($this->asUser) : null;
        $target = $this->target ? Employee::find($this->target) : null;
        $wantsReport = $this->drawer === 'preview' || $this->tab === 'fields';
        $report = $wantsReport && $as ? AccessReport::draft($as, $target, $this->role, $this->role->is_system ? $before['grants'] : $this->grants, $this->fields) : null;
        $extra = UserRole::inEffect()->where('role_id', $this->role->id)->with('user')->get();

        return view('livewire.role-permissions', [
            'editable' => $this->canEdit(), 'table' => $this->tab === 'permissions' ? $this->table() : [], 'catalog' => $catalog, 'scopes' => config('access.scopes'),
            'counts' => collect($catalog)->groupBy('module', true)->map(fn ($g) => ['held' => count(array_intersect_key($g->all(), $this->grants)), 'all' => $g->count()]),
            'dirty' => $before['grants'] != $this->grants || $before['fields'] != $this->fields || $this->name !== $this->role->name || $this->description !== (string) $this->role->description || $this->isActive !== $this->role->is_active,
            'lists' => $this->drawer === 'scopes' ? $this->scopeLists() : [],
            'people' => $wantsReport ? User::where('company_id', $company)->orderBy('name')->pluck('name', 'id') : [],
            'employees' => $wantsReport ? Employee::orderBy('display_name')->pluck('display_name', 'id') : [],
            'report' => $report, 'actions' => $report && $this->drawer === 'preview' ? $report->actions($this->previewModule, trim($this->previewSearch)) : [],
            'assigned' => User::where('company_id', $company)->where('role_id', $this->role->id)->orderBy('name')->get()->map(fn ($u) => (object) ['user' => $u, 'ends' => null, 'scope' => null])
                ->concat($extra->map(fn ($a) => (object) ['user' => $a->user, 'ends' => $a->ends_on, 'scope' => $a->scope === 'all' ? null : $a->scope]))->unique(fn ($r) => $r->user->id)->values(),
            'versions' => $this->tab === 'versions' ? RoleVersion::with('author')->where('role_id', $this->role->id)->orderByDesc('version')->get() : collect(),
            'shownVersion' => $this->versionId ? RoleVersion::where('role_id', $this->role->id)->find($this->versionId) : null,
        ]);
    }
}
