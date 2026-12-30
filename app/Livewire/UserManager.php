<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessApprovals;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * User role assignment. A person can hold several roles (one main role plus extra permanent or temporary ones);
 * their access is the combination, highest permission wins. Every role request waits for a Super Admin; removing
 * a role applies at once. People manage only those ranked below them, and never themselves.
 */
class UserManager extends Component
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'department', except: '')]
    public string $departmentFilter = '';

    #[Url(as: 'role', except: '')]
    public string $roleFilter = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(as: 'scope', except: '')]
    public string $scopeFilter = '';

    /** Opened from Role management's "Assign": /users?assign=<role id> */
    #[Url(as: 'assign', except: '')]
    public string $assignRole = '';

    /** '', assign or details */
    public string $panel = '';

    /** @var array<int, int> */
    public array $selected = [];

    /** @var array<int, int> */
    public array $targetIds = [];

    public string $roleId = '';

    public string $kind = 'permanent';

    public string $startsOn = '';

    public string $endsOn = '';

    public string $scope = '';

    public string $departmentId = '';

    public string $reason = '';

    public ?int $detailsId = null;

    public string $revokeReason = '';

    public function mount(): void
    {
        if ($this->assignRole !== '' && auth()->user()->can('users.update')) {
            $this->openAssign();
            $this->roleId = $this->assignRole;
        }
    }

    #[RequiresPermission('users.update')]
    public function openAssign(?int $userId = null): void
    {
        $this->resetValidation();
        $this->targetIds = $userId ? [$userId] : [];
        $this->roleId = '';
        $this->kind = 'permanent';
        $this->startsOn = today()->toDateString();
        $this->endsOn = '';
        $this->scope = '';
        $this->departmentId = '';
        $this->reason = '';
        $this->panel = 'assign';
    }

    #[RequiresPermission('users.update')]
    public function openBulk(): void
    {
        $ids = $this->selected;
        $this->openAssign();
        $this->targetIds = array_values(array_map('intval', $ids));
    }

    public function openDetails(int $userId): void
    {
        $this->detailsId = User::where('company_id', auth()->user()->company_id)->findOrFail($userId)->id;
        $this->revokeReason = '';
        $this->panel = 'details';
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'departmentFilter', 'roleFilter', 'type', 'scopeFilter']);
    }

    public function closePanel(): void
    {
        $this->panel = '';
        $this->assignRole = '';
    }

    public function updatedKind(string $value): void
    {
        if ($value === 'temporary' && $this->endsOn === '') {
            $this->endsOn = today()->addDays(30)->toDateString();
        }
    }

    #[RequiresPermission('users.update')]
    public function submit(AccessApprovals $approvals): void
    {
        $me = auth()->user();
        $this->targetIds = array_values(array_unique(array_map('intval', $this->targetIds)));
        $this->validate([
            'targetIds' => ['required', 'array', 'min:1', 'max:50'],
            'targetIds.*' => [Rule::exists('users', 'id')->where('company_id', $me->company_id)],
            'roleId' => ['required', Rule::exists('roles', 'id')->where('company_id', $me->company_id)],
            'kind' => ['required', Rule::in(array_keys(UserRole::KINDS))],
            'startsOn' => $this->kind === 'main' ? [] : ['required', 'date', 'after_or_equal:today'],
            'endsOn' => $this->kind === 'temporary' ? ['required', 'date', 'after_or_equal:startsOn', 'before_or_equal:'.today()->addYear()->toDateString()] : [],
            // A custom selection lives on the role itself, so it cannot be chosen for one assignment.
            'scope' => ['nullable', Rule::in(array_diff(array_keys(config('access.scopes')), ['custom']))],
            'departmentId' => ['nullable', Rule::exists('departments', 'id')->where('company_id', $me->company_id)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['endsOn.before_or_equal' => 'A temporary role can last up to one year. For longer, make it permanent.'],
            ['targetIds' => 'employee', 'roleId' => 'role', 'startsOn' => 'effective date', 'endsOn' => 'end date', 'reason' => 'reason']);

        $role = Role::findOrFail((int) $this->roleId);
        $done = [];
        $refused = [];
        foreach (User::whereIn('id', $this->targetIds)->get() as $target) {
            if ($error = $approvals->refusal($me, $target, $role, $this->kind)) {
                $refused[] = $target->name.': '.$error;

                continue;
            }
            $done[] = $approvals->request($me, $target, $role, [
                'kind' => $this->kind, 'starts_on' => $this->startsOn, 'ends_on' => $this->endsOn ?: null,
                'scope' => $this->scope ?: null, 'department_id' => $this->departmentId ?: null, 'reason' => $this->reason,
            ]);
        }

        if (! $done) {
            $this->addError('targetIds', implode(' ', $refused));

            return;
        }
        $applied = collect($done)->filter(fn ($a) => in_array($a->status, ['active', 'applied'], true))->count();
        $message = $applied
            ? $role->name.' given to '.count($done).' '.str('person')->plural(count($done)).'. You are the only Super Admin, so it applied at once and is flagged for review.'
            : 'Request sent: '.$role->name.' for '.count($done).' '.str('person')->plural(count($done)).'. A Super Admin must approve it.';
        session()->flash('status', $message);
        if ($refused) {
            session()->flash('error', 'Skipped — '.implode(' ', $refused));
        }
        $this->selected = [];
        $this->closePanel();
    }

    #[RequiresPermission('users.update')]
    public function revoke(int $assignmentId, AccessApprovals $approvals): void
    {
        $assignment = UserRole::with('role', 'user')->findOrFail($assignmentId);
        $this->validate(['revokeReason' => ['required', 'string', 'min:5', 'max:500']], [], ['revokeReason' => 'reason']);
        $approvals->revoke($assignment, auth()->user(), $this->revokeReason);
        $this->revokeReason = '';
        session()->flash('status', $assignment->role->name.' removed from '.$assignment->user->name.'.');
    }

    public function withdraw(int $assignmentId, AccessApprovals $approvals): void
    {
        $assignment = UserRole::with('user')->findOrFail($assignmentId);
        $approvals->withdraw($assignment, auth()->user());
        session()->flash('status', 'Request withdrawn.');
    }

    #[RequiresPermission('users.update')]
    public function toggleActive(int $userId, AccessApprovals $approvals): void
    {
        $user = User::where('company_id', auth()->user()->company_id)->findOrFail($userId);

        if ($error = $this->refusal($user) ?? ($user->is_active && $user->isSuperAdmin() && $approvals->lastSuperAdmin($user) ? 'There must always be at least one active Super Admin.' : null)) {
            session()->flash('error', $error);

            return;
        }
        if (! $user->is_active && Employee::onlyArchived()->where('user_id', $user->id)->exists()) {
            session()->flash('error', 'This employee is archived. Restore them in the employee directory first.');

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

    /** Roles the signed-in user may ask for: active, below their own rank (a Super Admin may ask for any). */
    public function assignable(Role $role): bool
    {
        $me = auth()->user();

        return app(AccessApprovals::class)->canGive($me, $role);
    }

    /** The widest reach a person has on any people-data screen they can open. */
    public static function visibility(User $user): string
    {
        if ($user->isSuperAdmin()) {
            return 'all';
        }
        $scopes = collect(Access::branches())->filter(fn ($b, $k) => ($b['scoped'] ?? false) && $user->hasPermission("$k.view"))
            ->keys()->map(fn ($k) => $user->scopeFor($k));

        return $scopes->isEmpty() ? 'own' : Access::widest($scopes->all());
    }

    public function render()
    {
        $me = auth()->user();
        $companyId = $me->company_id;
        $employees = Employee::with('department')->whereNotNull('user_id')->get()->keyBy('user_id');
        $assignments = UserRole::with('role', 'requester')->whereIn('status', ['active', 'pending'])->get();
        $inEffect = $assignments->filter(fn ($a) => $a->isInEffect())->groupBy('user_id');
        $upcoming = $assignments->filter(fn ($a) => $a->status === 'active' && ! $a->isInEffect() && $a->starts_on->isFuture())->groupBy('user_id');
        $pending = $assignments->where('status', 'pending')->groupBy('user_id');

        $users = User::with('role')->where('company_id', $companyId)
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$this->search}%")->orWhere('email', 'ilike', "%{$this->search}%")))
            ->orderBy('name')->get()
            ->map(function (User $u) use ($employees, $inEffect, $pending, $upcoming) {
                $extras = $inEffect->get($u->id, collect());
                $temp = $extras->where('kind', 'temporary')->sortBy('ends_on')->first();

                return (object) [
                    'user' => $u,
                    'employee' => $employees->get($u->id),
                    'extras' => $extras,
                    'upcoming' => $upcoming->get($u->id, collect()),
                    'pending' => $pending->get($u->id, collect()),
                    'nextEnd' => $temp,
                    'visibility' => self::visibility($u),
                ];
            })
            ->filter(fn ($row) => $this->departmentFilter === '' || (string) $row->employee?->department_id === $this->departmentFilter)
            ->filter(fn ($row) => $this->roleFilter === '' || (string) $row->user->role_id === $this->roleFilter || $row->extras->contains(fn ($a) => (string) $a->role_id === $this->roleFilter))
            ->filter(fn ($row) => match ($this->type) {
                'permanent' => $row->extras->where('kind', 'temporary')->isEmpty(),
                'temporary' => $row->extras->where('kind', 'temporary')->isNotEmpty(),
                'expiring' => $row->nextEnd && $row->nextEnd->daysLeft() <= 7,
                'pending' => $row->pending->isNotEmpty(),
                'multiple' => $row->extras->isNotEmpty(),
                default => true,
            })
            ->filter(fn ($row) => $this->scopeFilter === '' || $row->visibility === $this->scopeFilter)
            ->values();

        $roles = Role::orderByDesc('rank')->orderBy('name')->get();
        $panelData = [];
        if ($this->panel === 'assign') {
            $targets = User::with('role')->where('company_id', $companyId)->whereIn('id', $this->targetIds ?: [0])->get();
            $role = $this->roleId ? $roles->firstWhere('id', (int) $this->roleId) : null;
            $single = $targets->count() === 1 ? $targets->first() : null;
            $panelData = [
                'targets' => $targets,
                'pickable' => User::where('company_id', $companyId)->where('is_active', true)->where('id', '!=', $me->id)->orderBy('name')->get()
                    ->filter(fn ($u) => $this->refusal($u) === null && (! $role || ! $u->isSuperAdmin() || $this->kind === 'main'))->values(),
                'chosenRole' => $role,
                'conflict' => $single && $role ? $this->conflictNote($single, $role) : null,
                'sole' => app(AccessApprovals::class)->soleSuperAdmin($me),
                'approvers' => app(AccessApprovals::class)->approversFor($me)->where('is_active', true)->pluck('name'),
            ];
        }
        if ($this->panel === 'details' && $this->detailsId) {
            $person = User::with('role')->find($this->detailsId);
            $panelData = [
                'person' => $person,
                'history' => UserRole::with('role', 'requester', 'decider')->where('user_id', $this->detailsId)->latest()->limit(20)->get(),
                'canManagePerson' => $person && $this->refusal($person) === null && $me->can('users.update'),
            ];
        }

        return view('livewire.user-manager', [
            'rows' => $users,
            'roles' => $roles,
            'assignableRoles' => $roles->filter(fn ($r) => $this->assignable($r)),
            'departments' => Department::orderBy('name')->get(),
            'scopeLabels' => config('access.scopes'),
            'myRequests' => UserRole::with('role', 'user')->where('status', 'pending')
                ->when(! $me->isSuperAdmin(), fn ($q) => $q->where('requested_by', $me->id))->latest()->get(),
            'stats' => [
                'people' => User::where('company_id', $companyId)->where('is_active', true)->count(),
                'multiple' => $inEffect->keys()->count(),
                'temporary' => $assignments->filter(fn ($a) => $a->isInEffect() && $a->kind === 'temporary')->count(),
                'expiring' => $assignments->filter(fn ($a) => $a->isInEffect() && $a->kind === 'temporary' && $a->daysLeft() <= 7)->count(),
                'pending' => $assignments->where('status', 'pending')->count(),
            ],
        ] + $panelData);
    }

    /** What giving $role to $user would change: new permissions, overlap, and who they would combine with. */
    private function conflictNote(User $user, Role $role): array
    {
        $current = $user->isSuperAdmin() ? Access::keys() : $user->activeRoles()->flatMap(fn ($r) => $r->permissions ?? [])->unique()->values()->all();
        $grants = $role->grants();

        return [
            'adds' => array_values(array_diff($grants, $current)),
            'overlap' => count(array_intersect($grants, $current)),
            'combined' => $user->activeRoles()->pluck('name')->all(),
            'sensitive' => array_values(array_intersect(array_keys(config('access.sensitive')), array_diff($grants, $current))),
        ];
    }
}
