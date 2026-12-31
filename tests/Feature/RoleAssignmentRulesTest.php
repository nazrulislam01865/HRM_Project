<?php

use App\Livewire\EmployeeAccess;
use App\Livewire\RoleManager;
use App\Livewire\RolePermissions;
use App\Models\Company;
use App\Models\Department;
use App\Models\EmployeeAssignment;
use App\Models\Role;
use App\Models\RoleVersion;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessControl;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @return array{0: Company, 1: Collection<string, Role>, 2: User, 3: User, 4: User} company, roles, Super Administrator, HR Administrator, employee */
function rolesCompany(): array
{
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);
    $roles = Role::withoutGlobalScopes()->where('company_id', $company->id)->get()->keyBy('slug');
    $make = fn (string $slug) => User::factory()->create(['company_id' => $company->id, 'role_id' => $roles[$slug]->id]);

    return [$company, $roles, $make('super-admin'), $make('admin'), $make('employee')];
}

function giveRole(User $target, Role $role, array $extra = [])
{
    return Livewire::test(EmployeeAccess::class)->call('choose', $target->id)->set(['roleId' => (string) $role->id] + $extra)->call('assign');
}

test('a Super Administrator assigns an extra role at once, the roles combine, and removing it takes the access away', function () {
    [$company, $roles, $super, , $employee] = rolesCompany();
    test()->actingAs($super);
    giveRole($employee, $roles['line-manager'])->assertHasNoErrors();

    $extra = UserRole::where('user_id', $employee->id)->sole();
    expect($extra->status)->toBe('active')
        ->and($employee->fresh()->hasPermission('employee_profiles.view'))->toBeTrue()   // from Line Manager
        ->and($employee->fresh()->hasPermission('my_leave.create'))->toBeTrue()          // from Employee
        ->and($employee->fresh()->activeRoles()->pluck('slug')->all())->toBe(['employee', 'line-manager'])
        ->and($employee->notifications()->count())->toBe(1);
    giveRole($employee, $roles['line-manager'])->assertHasErrors('roleId');              // already has it

    Livewire::test(EmployeeAccess::class)->call('choose', $employee->id)->call('revoke', (string) $extra->id)->assertHasNoErrors();
    expect($extra->fresh()->status)->toBe('revoked')->and($employee->fresh()->hasPermission('employee_profiles.view'))->toBeFalse();

    // Removing the main role leaves them without access until another is given.
    Livewire::test(EmployeeAccess::class)->call('choose', $employee->id)->call('revoke', 'main');
    expect($employee->fresh()->role_id)->toBeNull();
    test()->get(route('users', ['status' => 'unassigned']))->assertOk()->assertSee($employee->name);
});

test('nobody hands out or loses the Super Administrator role, and HR cannot assign roles', function () {
    [, $roles, $super, $admin, $employee] = rolesCompany();
    test()->actingAs($super);
    giveRole($employee, $roles['super-admin'])->assertHasErrors('roleId');
    $roles['auditor']->update(['is_active' => false]);
    giveRole($employee, $roles['auditor'])->assertHasErrors('roleId');
    giveRole($employee, $roles['line-manager'], ['endsOn' => today()->subDay()->toDateString()])->assertHasErrors('endsOn');
    giveRole($employee, $roles['line-manager'], ['scope' => 'departments'])->assertHasErrors('scope');
    expect(fn () => app(AccessControl::class)->setLogin($super, false, $super))->toThrow(HttpException::class);

    test()->actingAs($admin);
    test()->get(route('users'))->assertForbidden();
    expect(fn () => app(AccessControl::class)->assign($employee, $roles['line-manager'], null, null, [], $admin))->toThrow(HttpException::class)
        ->and(UserRole::count())->toBe(0);
});

test('a role with an expiry warns 7 days and 1 day before, and ends by itself after the last day', function () {
    [, $roles, $super, , $employee] = rolesCompany();
    test()->actingAs($super);
    giveRole($employee, $roles['line-manager'], ['endsOn' => today()->addDays(10)->toDateString()])->assertHasNoErrors();
    $temp = UserRole::sole();
    $access = app(AccessControl::class);

    expect($access->sweep(today()->addDays(2)))->toBe([0, 0, 0])
        ->and($access->sweep(today()->addDays(3)))->toBe([0, 1, 0])   // 7 days left
        ->and($access->sweep(today()->addDays(4)))->toBe([0, 0, 0])   // already warned this week
        ->and($access->sweep(today()->addDays(9)))->toBe([0, 1, 0]);  // 1 day left

    $this->travelTo(today()->addDays(11));
    expect($employee->fresh()->hasPermission('employee_profiles.view'))->toBeFalse()  // past the last day, even before the sweep
        ->and($access->sweep())->toBe([1, 0, 0])
        ->and($temp->fresh()->status)->toBe('expired');
});

test('saving a role applies at once and keeps each version', function () {
    [, $roles, $super, , $employee] = rolesCompany();
    test()->actingAs($super);
    $role = $roles['employee'];
    expect($employee->fresh()->may('grades_master.view'))->toBeFalse();

    Livewire::test(RolePermissions::class, ['role' => $role])->call('toggle', 'grades_master.view')->call('save')->assertHasNoErrors();
    User::$accessVersion++;
    expect($employee->fresh()->may('grades_master.view'))->toBeTrue()
        ->and($role->fresh()->version)->toBe(2)->and(RoleVersion::where('role_id', $role->id)->count())->toBe(2);

    // Built-in roles keep their name; the Super Administrator role cannot be changed at all.
    Livewire::test(RolePermissions::class, ['role' => $role->fresh()])->set('name', 'Staff')->call('save');
    expect($role->fresh()->name)->toBe('Employee');
    Livewire::test(RolePermissions::class, ['role' => $roles['super-admin']])->call('toggle', 'grades_master.view')->assertForbidden();
});

test('a new role can start as a copy, and starts empty otherwise', function () {
    [, $roles, $super] = rolesCompany();
    test()->actingAs($super);
    Livewire::test(RoleManager::class)->call('openCreate', $roles['line-manager']->id)->set('name', 'Acting manager')->call('createRole')->assertHasNoErrors()->assertRedirect();
    Livewire::test(RoleManager::class)->call('openCreate')->set('name', 'Acting manager')->call('createRole')->assertHasErrors('name')->set('name', 'Clerk')->call('createRole')->assertHasNoErrors();
    expect(Role::where('name', 'Acting manager')->sole()->configuration()['grants'])->toEqual($roles['line-manager']->configuration()['grants'])
        ->and(Role::where('name', 'Clerk')->sole()->configuration()['grants'])->toBe([]);
});

test('a transfer is applied on its date, and a terminated employee comes back without roles or login', function () {
    [$company, $roles, $super, , $user] = rolesCompany();
    $employee = employeeFor($user, $company);
    $sales = Department::create(['company_id' => $company->id, 'name' => 'Sales']);
    test()->actingAs($super);
    $access = app(AccessControl::class);
    $access->lifecycle($employee, 'transfer', ['department_id' => $sales->id], today()->addDays(3)->toDateString(), 'New team', $super);
    expect($employee->fresh()->department_id)->not->toBe($sales->id)->and($access->sweep(today()->addDays(3)))->toBe([0, 0, 1])
        ->and($employee->fresh()->department_id)->toBe($sales->id)->and(EmployeeAssignment::sole()->status)->toBe('applied');

    $access->lifecycle($employee->fresh(), 'termination', [], today()->toDateString(), 'Left', $super);
    expect($user->fresh()->is_active)->toBeFalse()->and($employee->fresh()->status)->toBe('terminated');
    $access->lifecycle($employee->fresh(), 'rejoin', [], today()->toDateString(), 'Back', $super);
    expect($employee->fresh()->status)->toBe('active')->and($user->fresh()->role_id)->toBeNull()->and($user->fresh()->is_active)->toBeFalse();
    $access->setLogin($user->fresh(), true, $super);
    expect($user->fresh()->is_active)->toBeTrue();
});

test('the access pages open for a Super Administrator', function () {
    [, $roles, $super] = rolesCompany();
    test()->actingAs($super);
    foreach (['access-overview', 'users', 'roles', 'access-preview', 'approval-rules', 'approval-monitoring', 'audit'] as $page) {
        test()->get(route($page))->assertOk();
    }
    foreach (array_keys(RolePermissions::TABS) as $tab) {
        test()->get(route('roles.permissions', ['role' => $roles['admin'], 'tab' => $tab]))->assertOk();
    }
});
