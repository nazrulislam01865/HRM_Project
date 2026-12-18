<?php

use App\Livewire\EmployeeDirectory;
use App\Livewire\MasterData;
use App\Livewire\ProfileChangeReview;
use App\Livewire\RoleManager;
use App\Livewire\UserManager;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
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
    Livewire::test(App\Livewire\CompanySetup::class)->set('name', 'Hacked')->call('save')->assertForbidden();
    test()->get('/sent-emails')->assertForbidden();
    test()->get('/roles?role='.$roles['employee']->id)->assertOk()->assertSee('Only a Super Admin can change them');
    Livewire::test(RoleManager::class)->call('save')->assertForbidden();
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

test('the built-in Line Manager sees only their team, is kept informed, and does not approve', function () {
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
    test()->get(route('approvals'))->assertForbidden();

    $teamRequest = ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'x', 'changes' => [], 'status' => 'pending']);
    ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $outsider->id, 'reason' => 'x', 'changes' => [], 'status' => 'pending']);
    expect(ProfileChangeReview::reviewable($managerUser)->pluck('id')->all())->toBe([$teamRequest->id]);
    expect($managerUser->can('review', $report))->toBeFalse();
    // Informed once, about their own team only.
    expect($managerUser->notifications()->where('type', 'line-manager-update')->count())->toBe(1);
    test()->get(route('profile-changes'))->assertOk()->assertSee('Team Profile Changes')->assertDontSee('Approve Selected');

    // "My team" in the directory lists only their direct reports.
    $ids = Livewire::test(\App\Livewire\EmployeeDirectory::class)->call('toggleTeam')->viewData('employees')->pluck('id')->all();
    expect($ids)->toBe([$report->id]);

    // Dashboard and tracking show the team, without HR-only buttons.
    test()->get(route('dashboard'))->assertOk()->assertSee('My team')->assertSee('Team documents awaiting signature');
    test()->get(route('documents.tracking'))->assertOk()->assertDontSee('Assign New Document')->assertDontSee('Send Bulk Reminders');
});
test('ranks: admins manage employees only, cannot hand out Admin, and the last Super Admin stays', function () {
    [$company, $super, $admin, $employeeUser, $roles] = accessCompany();
    $otherAdmin = User::factory()->create(['company_id' => $company->id, 'role_id' => $roles['admin']->id]);

    test()->actingAs($admin);
    Livewire::test(UserManager::class)->call('changeRole', $employeeUser->id, $roles['admin']->id);
    expect($employeeUser->fresh()->role_id)->toBe($roles['employee']->id);
    Livewire::test(UserManager::class)->call('toggleActive', $otherAdmin->id);
    expect($otherAdmin->fresh()->is_active)->toBeTrue();
    Livewire::test(UserManager::class)->call('toggleActive', $super->id);
    expect($super->fresh()->is_active)->toBeTrue();
    Livewire::test(UserManager::class)->call('toggleActive', $employeeUser->id);
    expect($employeeUser->fresh()->is_active)->toBeFalse();

    test()->actingAs($super);
    Livewire::test(UserManager::class)->call('changeRole', $employeeUser->id, $roles['admin']->id);
    expect($employeeUser->fresh()->role_id)->toBe($roles['admin']->id);

    // A Super Admin may appoint or step down another Super Admin, never themself.
    $secondSuper = User::factory()->create(['company_id' => $company->id, 'role_id' => $roles['super-admin']->id]);
    Livewire::test(UserManager::class)->call('changeRole', $secondSuper->id, $roles['admin']->id);
    expect($secondSuper->fresh()->role_id)->toBe($roles['admin']->id);
    Livewire::test(UserManager::class)->call('changeRole', $super->id, $roles['admin']->id);
    Livewire::test(UserManager::class)->call('toggleActive', $super->id);
    expect($super->fresh()->role_id)->toBe($roles['super-admin']->id)->and($super->fresh()->is_active)->toBeTrue();
});

test('someone with roles.update cannot grant protected keys or keys they do not hold, and cannot edit their own role', function () {
    [$company] = accessCompany();
    $editorRole = Role::create(['company_id' => $company->id, 'name' => 'Access officer', 'rank' => 50, 'permissions' => ['roles.view', 'directory.view', 'reports.view']]);
    // Protected keys can only be put on a role by a Super Admin; set it directly for this test.
    $editorRole->forceFill(['permissions' => [...$editorRole->permissions, 'roles.update']])->saveQuietly();
    $target = Role::create(['company_id' => $company->id, 'name' => 'Clerk', 'rank' => 20, 'permissions' => ['directory.view']]);
    test()->actingAs(User::factory()->create(['company_id' => $company->id, 'role_id' => $editorRole->id]));

    Livewire::test(RoleManager::class)->call('select', $target->id)
        ->set('permissions', ['directory.view', 'reports.view', 'audit.view', 'grades.delete'])->call('save')->assertHasNoErrors();
    expect($target->fresh()->permissions)->toBe(['directory.view', 'reports.view']);

    Livewire::test(RoleManager::class)->call('select', $editorRole->id)->call('save')->assertForbidden();
});

test('the Super Admin role is locked to everything and built-in roles cannot be deleted', function () {
    [$company, $super, , , $roles] = accessCompany();
    test()->actingAs($super);

    Livewire::test(RoleManager::class)->call('select', $roles['super-admin']->id)->assertSee('cannot be changed')->call('save')->assertForbidden();
    Livewire::test(RoleManager::class)->call('delete', $roles['employee']->id);
    expect(Role::find($roles['employee']->id))->not->toBeNull();
    Livewire::test(RoleManager::class)->call('setMode', 'compare')->assertSee('Super Admin')->assertSee('Admin')->assertSee('Employee');
});
