<?php

namespace App\Livewire;

use App\Livewire\Concerns\PicksScope;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Support\RequiresPermission;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Assign roles to employees who already exist, switch their login on or off, and record what changes in their employment. */
class EmployeeAccess extends Component
{
    use PicksScope;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $departmentId = '';

    /** The chosen login. */
    #[Url(as: 'user')]
    public ?int $userId = null;

    public string $roleId = '';

    public string $endsOn = '';

    public string $scope = '';

    public array $custom = ['departments' => [], 'offices' => [], 'employees' => []];

    public bool $lifecycle = false;

    public string $lifecycleType = 'transfer';

    public string $toDepartment = '';

    public string $toOffice = '';

    public string $toPosition = '';

    public string $managerId = '';

    public string $effectiveOn = '';

    public string $reason = '';

    public const STATUSES = ['assigned' => 'Assigned', 'unassigned' => 'Unassigned', 'inactive' => 'Inactive', 'protected' => 'System protected'];

    public function choose(int $userId): void
    {
        $this->userId = $this->person($userId)->id;
        $this->clearForm();
    }

    public function closePanel(): void
    {
        $this->userId = null;
        $this->clearForm();
    }

    private function clearForm(): void
    {
        $this->reset('roleId', 'endsOn', 'scope', 'custom', 'lifecycle');
        $this->resetValidation();
    }

    private function person(?int $id = null): User
    {
        return User::where('company_id', auth()->user()->company_id)->findOrFail($id ?? $this->userId);
    }

    #[RequiresPermission('users.update')]
    public function assign(AccessControl $access): void
    {
        $data = $this->validate([
            'roleId' => ['required', Rule::exists('roles', 'id')->where('company_id', auth()->user()->company_id)],
            'endsOn' => ['nullable', 'date', 'after_or_equal:today'],
            'scope' => ['nullable', Rule::in(array_keys(config('access.scopes')))],
        ], ['endsOn.after_or_equal' => 'The expiry must be today or later.'], ['roleId' => 'role', 'endsOn' => 'expiry', 'scope' => 'assignment scope']);
        if ($this->scope && $this->isIncomplete($this->scope, $this->custom)) {
            $this->addError('scope', 'Choose at least one entry for this scope.');

            return;
        }
        $role = Role::findOrFail((int) $data['roleId']);
        $limit = $this->scope === 'all' ? '' : $this->scope;
        $access->assign($this->person(), $role, $this->endsOn ?: null, $limit ?: null, $this->cleanCustom($limit, $this->custom), auth()->user());
        $this->clearForm();
        session()->flash('status', $role->name.' assigned to '.$this->person()->name.'.');
    }

    #[RequiresPermission('users.update')]
    public function revoke(string $id, AccessControl $access): void
    {
        $access->remove($this->person(), $id, auth()->user());
        session()->flash('status', 'Role removed.');
    }

    #[RequiresPermission('users.update')]
    public function changeLogin(bool $active, AccessControl $access): void
    {
        $access->setLogin($this->person(), $active, auth()->user());
        session()->flash('status', $this->person()->name.($active ? ' can sign in now.' : ' can no longer sign in.'));
    }

    #[RequiresPermission('users.update')]
    public function openLifecycle(): void
    {
        $employee = Employee::where('user_id', $this->userId)->firstOrFail();
        $this->lifecycleType = $employee->status === 'terminated' ? 'rejoin' : 'transfer';
        $this->toDepartment = (string) $employee->department_id;
        $this->toOffice = (string) $employee->office_city;
        $this->toPosition = (string) $employee->position_id;
        $this->managerId = (string) $employee->reporting_manager_id;
        $this->effectiveOn = today()->toDateString();
        $this->reason = '';
        $this->resetValidation();
        $this->lifecycle = true;
    }

    public function closeLifecycle(): void
    {
        $this->lifecycle = false;
    }

    #[RequiresPermission('users.update')]
    public function saveLifecycle(AccessControl $access): void
    {
        $company = auth()->user()->company_id;
        $type = $this->lifecycleType;
        $this->validate([
            'lifecycleType' => ['required', Rule::in(array_keys(EmployeeAssignment::LIFECYCLE))],
            'toDepartment' => $type === 'transfer' ? ['required', Rule::exists('departments', 'id')->where('company_id', $company)] : [],
            'toOffice' => $type === 'transfer' ? ['required', 'string', 'max:100'] : [],
            'toPosition' => match ($type) {
                'transfer' => ['required', Rule::exists('positions', 'id')->where('department_id', $this->toDepartment)],
                'promotion' => ['required', Rule::exists('positions', 'id')->where('company_id', $company)],
                default => [],
            },
            'managerId' => $type === 'manager' ? ['nullable', Rule::exists('employees', 'id')->where('company_id', $company)] : [],
            'effectiveOn' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['toPosition.exists' => 'Choose a designation of the new department.'],
            ['toDepartment' => 'department', 'toOffice' => 'branch', 'toPosition' => 'designation', 'managerId' => 'manager', 'effectiveOn' => 'effective date']);
        $employee = Employee::where('user_id', $this->userId)->firstOrFail();
        $change = $access->lifecycle($employee, $type, match ($type) {
            'transfer' => ['department_id' => (int) $this->toDepartment, 'office_city' => $this->toOffice, 'position_id' => (int) $this->toPosition],
            'promotion' => ['position_id' => (int) $this->toPosition],
            'manager' => ['manager_id' => (int) $this->managerId ?: null],
            default => [],
        }, $this->effectiveOn, trim($this->reason), auth()->user());
        $this->lifecycle = false;
        session()->flash('status', EmployeeAssignment::LIFECYCLE[$type].($change->status === 'scheduled' ? ' planned for '.$change->effective_date->format('d M Y').'.' : ' recorded.'));
    }

    /** Assigned, unassigned, inactive or protected. */
    private function accessStatus(User $user, Collection $roles): string
    {
        return match (true) {
            $user->isSuperAdmin() => 'protected',
            ! $user->is_active => 'inactive',
            $roles->isEmpty() => 'unassigned',
            default => 'assigned',
        };
    }

    public function render(AccessControl $access)
    {
        $me = auth()->user();
        $people = Employee::with('department', 'position')->get()->keyBy('user_id');
        $rows = User::with('role')->where('company_id', $me->company_id)->orderBy('name')->get()->map(function (User $u) use ($people, $access) {
            $roles = $access->rolesOf($u);

            return (object) ['user' => $u, 'employee' => $people->get($u->id), 'roles' => $roles, 'status' => $this->accessStatus($u, $roles)];
        });
        $find = mb_strtolower(trim($this->search));
        $shown = $rows->filter(fn ($r) => ($find === '' || str_contains(mb_strtolower($r->user->name.' '.$r->user->email.' '.$r->employee?->employee_code), $find))
            && ($this->status === '' || $r->status === $this->status) && ($this->departmentId === '' || (string) $r->employee?->department_id === $this->departmentId))->values();
        $chosen = $this->userId ? $rows->first(fn ($r) => $r->user->id === $this->userId) : null;

        return view('livewire.employee-access', [
            'rows' => $shown, 'chosen' => $chosen, 'waiting' => Employee::whereNull('user_id')->count(),
            'canChange' => $me->isSuperAdmin() && $chosen && $chosen->status !== 'protected' && $chosen->user->id !== $me->id,
            'roles' => Role::where('is_system', false)->where('is_active', true)->orderByDesc('rank')->orderBy('name')->get(),
            'departments' => Department::orderBy('name')->pluck('name', 'id'), 'scopes' => config('access.scopes'), 'lists' => $this->scopeLists(),
            'positions' => $this->lifecycle ? Position::where('is_active', true)->when($this->lifecycleType === 'transfer', fn ($q) => $q->where('department_id', (int) $this->toDepartment))->orderBy('name')->pluck('name', 'id') : collect(),
            'managers' => $this->lifecycle ? Employee::where('status', '!=', 'terminated')->where('id', '!=', $chosen?->employee?->id)->orderBy('display_name')->pluck('display_name', 'id') : collect(),
            'history' => $this->lifecycle && $chosen?->employee ? EmployeeAssignment::with('author')->where('employee_id', $chosen->employee->id)->latest('id')->limit(15)->get() : collect(),
        ]);
    }
}
