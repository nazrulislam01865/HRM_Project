<?php

use App\Livewire\CompanySetup;
use App\Livewire\EmployeeDirectory;
use App\Livewire\MasterData;
use App\Livewire\ProfileChangeReview;
use App\Livewire\RoleManager;
use App\Livewire\RolePermissions;
use App\Livewire\UserManager;
use App\Models\Company;
use App\Models\Department;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Support\Access;
use Livewire\Livewire;

/** A company with the three built-in roles and one user in each. */
function accessCompany(): array
{
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    $super = Role::ensureDefaults($company->id);
    $roles = Role::withoutGlobalScopes()->where('company_id', $company->id)->get()->keyBy('slug');
    $make = fn (string $slug) => User::factory()->create(['company_id' => $company->id, 'role_id' => $roles[$slug]->id]);

    return [$company, $make('super-admin'), $make('admin'), $make('employee'), $roles];
}

/** The Super Admin may hand user management back to the HR Administrator; the rank rules then still apply. */
function letHrAdminManageUsers(User $admin): void
{
    $admin->role->update(['permissions' => [...$admin->role->permissions, 'users.view', 'users.update', 'roles.view']]);
    test()->actingAs($admin->fresh());
}

test('the tree gives every branch key, translates old keys and turns view on with any other action', function () {
    expect(Access::keys())->toContain('add_employee.create', 'employee_profiles.sensitive', 'sent_emails.view')
        ->and(Access::normalize(['employees.view']))->toBe(['directory.view'])
        ->and(Access::normalize(['org_structure.delete']))->toBe(['org_structure.view', 'org_structure.delete'])
        ->and(Access::normalize(['bogus.key', 'grades.fly']))->toBe([])
        ->and(Access::normalize(['reports.view']))->toBe(['reports.view'])
        ->and(Access::fromLegacy(['reports.view', 'profile.self']))->toBe(['profile.update', 'reports.view', 'reports.export']);
});

test('admin adds employees but cannot delete master data, change company settings or read sent emails', function () {
    [$company, , $admin, , $roles] = accessCompany();
    $dept = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Ops']);
    test()->actingAs($admin);

    test()->get('/employees/create')->assertOk();
    test()->get('/master-data')->assertOk()->assertDontSee('deleteDepartment(');
    Livewire::test(MasterData::class)->call('deleteDepartment', $dept->id)->assertForbidden();
    expect(Department::find($dept->id))->not->toBeNull();

    test()->get('/company')->assertOk()->assertSee('Only a Super Admin can change them');
    Livewire::test(CompanySetup::class)->set('name', 'Hacked')->call('save')->assertForbidden();
    test()->get('/sent-emails')->assertForbidden();
    // Users, roles and approval workflows belong to the Super Admin, unless that role is given "view" again.
    foreach (['/roles', '/users', '/approval-rules'] as $page) {
        test()->get($page)->assertForbidden();
    }
    letHrAdminManageUsers($admin);
    test()->get('/roles')->assertOk()->assertSee('Only a Super Admin creates, changes or deletes them');
    Livewire::test(RoleManager::class)->call('openCreate')->assertForbidden();
});

test('a view-only role sees the page but every change it posts is refused', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['org_structure.view']));

    test()->get('/master-data')->assertOk()->assertDontSee('+ Add Department');
    Livewire::test(MasterData::class)->set('departmentName', 'Finance')->call('addDepartment')->assertForbidden();
    Livewire::test(MasterData::class)->call('export')->assertForbidden();
    expect(Department::count())->toBe(0);
});

test('employees browse the directory but only open their own full profile, and cannot export', function () {
    [$company, , , $employeeUser] = accessCompany();
    $me = employeeFor($employeeUser, $company, 'EMP-1');
    $colleague = employeeFor(null, $company, 'EMP-2');
    test()->actingAs($employeeUser);

    test()->get('/employees')->assertOk()->assertDontSee('Export CSV')->assertDontSee('Add Employee')
        ->assertDontSee(route('employees.show', $colleague), false);
    test()->get(route('employees.show', $me))->assertOk();
    test()->get(route('employees.show', $colleague))->assertForbidden();
    Livewire::test(EmployeeDirectory::class)->call('export')->assertForbidden();
    test()->get('/employees/create')->assertForbidden();

    $html = test()->get('/')->getContent();
    expect($html)->toContain('Employee directory')->not->toContain('Add employee')->not->toContain('Reporting &amp; Admin');
});

test('the NID number and file stay hidden without the sensitive-data key', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(null, $company, 'EMP-9');
    $employee->profileRecord()->update(['id_document_type' => 'nid', 'id_document_number' => '1234567890', 'id_document_path' => 'ids/x.pdf', 'id_document_name' => 'nid.pdf']);

    test()->actingAs(makeUser($company, ['employee_profiles.view']));
    test()->get(route('employees.show', $employee))->assertOk()->assertDontSee('1234567890')->assertSee('•••• 7890');
    test()->get(route('employees.id-document', $employee))->assertForbidden();

    test()->actingAs(makeUser($company, ['employee_profiles.view', 'employee_profiles.sensitive']));
    test()->get(route('employees.show', $employee))->assertOk()->assertSee('1234567890');
});

test('the built-in Line Manager sees only their team, is not told about profile changes, and does not approve', function () {
    [$company] = accessCompany();
    $lmRole = Role::where('slug', 'line-manager')->firstOrFail();
    expect($lmRole->isBuiltIn())->toBeTrue()
        ->and($lmRole->scopeFor('employee_profiles'))->toBe('team')
        ->and($lmRole->scopeFor('tracking'))->toBe('team')
        ->and($lmRole->permissions)->toContain('profile_changes.view')->not->toContain('profile_changes.approve');

    $managerUser = User::factory()->create(['company_id' => $company->id, 'role_id' => $lmRole->id]);
    $manager = employeeFor($managerUser, $company, 'M-1');
    $report = employeeFor(User::factory()->create(['company_id' => $company->id]), $company, 'R-1');
    $report->update(['reporting_manager_id' => $manager->id]);
    $outsider = employeeFor(null, $company, 'O-1');

    test()->actingAs($managerUser);
    test()->get(route('employees.show', $report))->assertOk();
    test()->get(route('employees.show', $outsider))->assertForbidden();
    // My approvals is open to every employee (it lists only what is assigned to them).
    test()->get(route('approvals'))->assertOk();

    $teamRequest = ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'x', 'changes' => [], 'status' => 'pending']);
    ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $outsider->id, 'reason' => 'x', 'changes' => [], 'status' => 'pending']);
    expect(ProfileChangeReview::reviewable($managerUser)->pluck('id')->all())->toBe([$teamRequest->id]);
    expect($managerUser->can('review', $report))->toBeFalse();
    // Line Managers hear only about their team's leave, not profile changes.
    expect($managerUser->notifications()->where('type', 'line-manager-update')->count())->toBe(0);
    test()->get(route('profile-changes'))->assertOk()->assertSee('Team Profile Changes')->assertDontSee('Approve Selected');

    // "My team" in the directory lists only their direct reports.
    $ids = Livewire::test(EmployeeDirectory::class)->call('setCircle', 'team')->viewData('employees')->pluck('id')->all();
    expect($ids)->toBe([$report->id]);

    // Dashboard and tracking show the team, without HR-only buttons.
    test()->get(route('dashboard'))->assertOk()->assertSee('My team')->assertSee('Team documents awaiting signature');
    test()->get(route('documents.tracking'))->assertOk()->assertDontSee('Assign New Document')->assertDontSee('Send Bulk Reminders');
});
test('ranks: admins manage employees only, cannot hand out Admin, and the last Super Admin stays', function () {
    [$company, $super, $admin, $employeeUser, $roles] = accessCompany();
    $otherAdmin = User::factory()->create(['company_id' => $company->id, 'role_id' => $roles['admin']->id]);
    $ask = fn (User $target, Role $role, string $kind = 'main') => Livewire::test(UserManager::class)->call('openAssign', $target->id)
        ->set('roleId', (string) $role->id)->set('kind', $kind)->set('reason', 'Needed for the audit')->call('submit');

    letHrAdminManageUsers($admin);
    $ask($employeeUser, $roles['admin'])->assertHasErrors('targetIds');
    expect($employeeUser->fresh()->role_id)->toBe($roles['employee']->id);
    Livewire::test(UserManager::class)->call('toggleActive', $otherAdmin->id);
    expect($otherAdmin->fresh()->is_active)->toBeTrue();
    Livewire::test(UserManager::class)->call('toggleActive', $super->id);
    expect($super->fresh()->is_active)->toBeTrue();
    Livewire::test(UserManager::class)->call('toggleActive', $employeeUser->id);
    expect($employeeUser->fresh()->is_active)->toBeFalse();
    $employeeUser->forceFill(['is_active' => true])->save();

    // The sole Super Admin's change applies at once (flagged); nobody else could approve it.
    test()->actingAs($super);
    $ask($employeeUser, $roles['admin'])->assertHasNoErrors();
    expect($employeeUser->fresh()->role_id)->toBe($roles['admin']->id)
        ->and(UserRole::where('user_id', $employeeUser->id)->first()->compensating)->toBeTrue();

    // With a second Super Admin, a Super Admin's request waits for the other one.
    $secondSuper = User::factory()->create(['company_id' => $company->id, 'role_id' => $roles['super-admin']->id]);
    $ask($secondSuper, $roles['admin'])->assertHasNoErrors();
    expect($secondSuper->fresh()->role_id)->toBe($roles['super-admin']->id);
    $ask($super, $roles['admin'])->assertHasErrors('targetIds'); // never themself
    Livewire::test(UserManager::class)->call('toggleActive', $super->id);
    expect($super->fresh()->role_id)->toBe($roles['super-admin']->id)->and($super->fresh()->is_active)->toBeTrue();
});

test('only a Super Admin changes role permissions; others with roles.update are refused', function () {
    [$company] = accessCompany();
    $editorRole = Role::create(['company_id' => $company->id, 'name' => 'Access officer', 'rank' => 50, 'permissions' => ['roles.view', 'directory.view', 'reports.view']]);
    $editorRole->forceFill(['permissions' => [...$editorRole->permissions, 'roles.update']])->saveQuietly();
    $target = Role::create(['company_id' => $company->id, 'name' => 'Clerk', 'rank' => 20, 'permissions' => ['directory.view']]);
    test()->actingAs(User::factory()->create(['company_id' => $company->id, 'role_id' => $editorRole->id]));

    test()->get(route('roles.permissions', $target))->assertOk()->assertSee('Only a Super Admin can change it');
    Livewire::test(RolePermissions::class, ['role' => $target])->set('permissions', ['directory.view', 'reports.view'])->call('save')->assertForbidden();
    expect($target->fresh()->permissions)->toBe(['directory.view']);
});

test('the Super Admin role is locked to everything and built-in roles cannot be deleted', function () {
    [$company, $super, , , $roles] = accessCompany();
    test()->actingAs($super);

    Livewire::test(RolePermissions::class, ['role' => $roles['super-admin']])->assertSee('cannot be changed')->call('save')->assertForbidden();
    Livewire::test(RoleManager::class)->call('delete', $roles['employee']->id);
    expect(Role::find($roles['employee']->id))->not->toBeNull();
    Livewire::test(RoleManager::class)->call('setMode', 'compare')->assertSee('Super Admin')->assertSee('Admin')->assertSee('Employee');
});
