<?php

use App\Livewire\AccessApprovals as AccessApprovalsPage;
use App\Livewire\RolePermissions;
use App\Livewire\UserManager;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\RoleChange;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessApprovals;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** A company with two Super Admins, an Admin and an Employee. */
function rolesCompany(): array
{
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);
    $roles = Role::withoutGlobalScopes()->where('company_id', $company->id)->get()->keyBy('slug');
    // These rules matter once the HR Administrator may manage users at all.
    $roles['admin']->update(['permissions' => [...$roles['admin']->permissions, 'users.view', 'users.update', 'roles.view']]);
    $make = fn (string $slug) => User::factory()->create(['company_id' => $company->id, 'role_id' => $roles[$slug]->id]);

    return [$company, $roles, $make('super-admin'), $make('super-admin'), $make('admin'), $make('employee')];
}

function askRole(User $target, Role $role, string $kind = 'permanent', array $extra = [])
{
    $c = Livewire::test(UserManager::class)->call('openAssign', $target->id)
        ->set('roleId', (string) $role->id)->set('kind', $kind)->set('reason', 'Covering for leave');
    foreach ($extra as $k => $v) {
        $c->set($k, $v);
    }

    return $c->call('submit');
}

test('an extra role adds access only after a Super Admin approves it, and access combines with the widest scope', function () {
    [$company, $roles, $super, , $admin, $employee] = rolesCompany();
    test()->actingAs($admin);
    askRole($employee, $roles['line-manager'])->assertHasNoErrors();

    $request = UserRole::where('user_id', $employee->id)->firstOrFail();
    expect($request->status)->toBe('pending')
        ->and($employee->fresh()->hasPermission('employee_profiles.view'))->toBeFalse()
        ->and($super->notifications()->count())->toBe(1);

    // The requester cannot approve; a Super Admin can.
    test()->actingAs($admin)->get(route('access-approvals'))->assertForbidden();
    test()->actingAs($super);
    Livewire::test(AccessApprovalsPage::class)->call('decideRequest', $request->id, true);
    $fresh = $employee->fresh();
    expect($request->fresh()->status)->toBe('active')
        ->and($fresh->hasPermission('employee_profiles.view'))->toBeTrue()  // from Line Manager
        ->and($fresh->hasPermission('directory.view'))->toBeTrue()          // from Employee
        ->and($fresh->scopeFor('employee_profiles'))->toBe('team')
        ->and($fresh->activeRoles()->pluck('slug')->all())->toBe(['employee', 'line-manager'])
        ->and(User::withPermission('employee_profiles.view', $company->id)->pluck('id'))->toContain($employee->id);

    // A per-assignment scope override wins for that role, and the widest across roles counts.
    $request->update(['scope' => 'department']);
    expect($employee->fresh()->scopeFor('employee_profiles'))->toBe('department');
});

test('nobody approves their own request, rejection needs a reason, and removal takes access away at once', function () {
    [, $roles, $super, $super2, , $employee] = rolesCompany();
    test()->actingAs($super);
    askRole($employee, $roles['line-manager'])->assertHasNoErrors();
    $request = UserRole::firstOrFail();
    expect($request->status)->toBe('pending'); // a second Super Admin exists

    expect(fn () => app(AccessApprovals::class)->decide($request, $super, true))->toThrow(HttpException::class);
    Livewire::test(AccessApprovalsPage::class)->assertSee('another Super Admin must decide');

    test()->actingAs($super2);
    Livewire::test(AccessApprovalsPage::class)->call('decideRequest', $request->id, false)->assertHasErrors('notes.r'.$request->id);
    Livewire::test(AccessApprovalsPage::class)->call('decideRequest', $request->id, true);
    expect($employee->fresh()->hasPermission('employee_profiles.view'))->toBeTrue();

    Livewire::test(UserManager::class)->call('openDetails', $employee->id)->set('revokeReason', 'Back from leave')->call('revoke', $request->id);
    expect($request->fresh()->status)->toBe('revoked')->and($employee->fresh()->hasPermission('employee_profiles.view'))->toBeFalse();
});

test('requests that break the rules are refused', function () {
    [, $roles, $super, , $admin, $employee] = rolesCompany();
    test()->actingAs($admin);
    askRole($employee, $roles['admin'])->assertHasErrors('targetIds');                    // cannot hand out their own rank
    askRole($admin, $roles['line-manager'])->assertHasErrors('targetIds');                // never themself
    askRole($employee, $roles['line-manager'], 'temporary', ['endsOn' => ''])->assertHasErrors('endsOn');
    askRole($employee, $roles['line-manager'], 'temporary', ['endsOn' => today()->addYears(2)->toDateString()])->assertHasErrors('endsOn');
    Livewire::test(UserManager::class)->call('openAssign', $employee->id)->set('roleId', (string) $roles['line-manager']->id)->call('submit')->assertHasErrors('reason');

    test()->actingAs($super);
    askRole($employee, $roles['super-admin'])->assertHasErrors('targetIds');              // Super Admin is main-role only
    askRole($employee, $roles['employee'])->assertHasErrors('targetIds');                 // already has it
    expect(UserRole::count())->toBe(0);
});

test('temporary roles warn 7 days and 1 day before, and end by themselves after the last day', function () {
    [, $roles, $super, $super2, , $employee] = rolesCompany();
    test()->actingAs($super);
    askRole($employee, $roles['line-manager'], 'temporary', ['endsOn' => today()->addDays(10)->toDateString()])->assertHasNoErrors();
    $temp = UserRole::firstOrFail();
    app(AccessApprovals::class)->decide($temp, $super2, true);
    $sweeper = app(AccessApprovals::class);

    expect($sweeper->sweep(today()->addDays(2)))->toBe([0, 0]);
    expect($sweeper->sweep(today()->addDays(3)))->toBe([0, 1]);   // 7 days left
    expect($sweeper->sweep(today()->addDays(4)))->toBe([0, 0]);   // already warned this week
    expect($sweeper->sweep(today()->addDays(9)))->toBe([0, 1]);   // 1 day left
    expect($employee->notifications()->where('data', 'like', '%ends%')->count())->toBe(2);

    $this->travelTo(today()->addDays(11));
    expect($employee->fresh()->hasPermission('employee_profiles.view'))->toBeFalse(); // past the last day, even before the sweep
    expect($sweeper->sweep())->toBe([1, 0]);
    expect($temp->fresh()->status)->toBe('expired');
});

test('a role permission change waits for a second Super Admin; the sole Super Admin applies it flagged', function () {
    [$company, $roles, $super, $super2, $admin] = rolesCompany();
    $lm = $roles['line-manager'];
    test()->actingAs($super);

    Livewire::test(RolePermissions::class, ['role' => $lm])->call('toggle', 'reports.view')->set('reason', 'Managers need reports')->call('save')->assertHasNoErrors();
    $change = RoleChange::firstOrFail();
    expect($change->status)->toBe('pending')->and($lm->fresh()->permissions)->not->toContain('reports.view');
    Livewire::test(RolePermissions::class, ['role' => $lm])->assertSee('waiting for a second Super Admin');

    test()->actingAs($super2);
    Livewire::test(AccessApprovalsPage::class)->set('tab', 'changes')->assertSee('Change to Line Manager')->call('decideChange', $change->id, true);
    expect($lm->fresh()->permissions)->toContain('reports.view');

    // With only one Super Admin left, the change applies at once and Admins are told.
    $super2->forceFill(['is_active' => false])->save();
    test()->actingAs($super);
    Livewire::test(RolePermissions::class, ['role' => $lm])->call('toggle', 'reports.view')->call('save');
    expect($lm->fresh()->permissions)->not->toContain('reports.view')
        ->and(RoleChange::latest('id')->first()->compensating)->toBeTrue()
        ->and($admin->notifications()->count())->toBe(1);
});

test('the matrix shows inheritance, copies, bulk scope and reset to default', function () {
    [, $roles, $super] = rolesCompany();
    $super2 = User::where('id', '!=', $super->id)->whereHas('role', fn ($q) => $q->where('is_system', true))->first();
    $super2->forceFill(['is_active' => false])->save();
    test()->actingAs($super);
    $custom = Role::create(['name' => 'Acting manager', 'parent_id' => $roles['line-manager']->id, 'permissions' => $roles['line-manager']->permissions, 'scopes' => $roles['line-manager']->scopes]);

    $c = Livewire::test(RolePermissions::class, ['role' => $custom]);
    expect($c->instance()->rowStatus('employee_profiles', $custom->defaults()))->toBe('inherited');
    $c->set('bulkScope', 'department');
    expect($c->get('scopes')['employee_profiles'])->toBe('department')
        ->and($c->instance()->rowStatus('employee_profiles', $custom->defaults()))->toBe('modified');
    $c->call('resetToDefault');
    expect($c->get('scopes')['employee_profiles'])->toBe('team');
    $c->set('copyFrom', (string) $roles['admin']->id);
    expect($c->get('permissions'))->toContain('add_employee.create');

    test()->get(route('roles.permissions', $custom))->assertOk()->assertSee('Inherited')->assertSee('Sensitive data')->assertSee('High risk');
});

test('the role pages and filters render for a Super Admin and an Admin', function () {
    [, $roles, $super, $super2, $admin, $employee] = rolesCompany();
    $dept = Department::create(['company_id' => $employee->company_id, 'name' => 'Ops']);
    test()->actingAs($super);
    askRole($employee, $roles['line-manager'], 'temporary', ['endsOn' => today()->addDays(5)->toDateString()]);
    app(AccessApprovals::class)->decide(UserRole::firstOrFail(), $super2, true);

    test()->get(route('roles'))->assertOk()->assertSee('Pending assignee reviews')->assertSee('LINE_MGR')->assertSee('System');
    test()->get(route('users'))->assertOk()->assertSee('Expiring in 5 days')->assertSee('Combined');
    test()->get(route('users', ['type' => 'expiring']))->assertOk()->assertSee($employee->name)->assertDontSee($admin->email);
    test()->get(route('users', ['department' => $dept->id]))->assertOk()->assertSee('Nobody matches these filters');
    test()->get(route('users', ['assign' => $roles['line-manager']->id]))->assertOk()->assertSee('Send to another Super Admin');
    test()->get(route('access-approvals'))->assertOk();

    test()->actingAs($admin);
    test()->get(route('roles'))->assertOk()->assertDontSee('Create new role');
    test()->get(route('roles.permissions', $roles['admin']))->assertOk()->assertSee('Only a Super Admin can change it');
    test()->get(route('users'))->assertOk()->assertSee('Assign role');
});
