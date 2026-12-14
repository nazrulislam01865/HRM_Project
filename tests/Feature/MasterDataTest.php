<?php

use App\Livewire\MasterData;
use App\Livewire\RoleManager;
use App\Models\Company;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;

function makeUser(Company $company, array $permissions = []): User
{
    $role = Role::withoutGlobalScopes()->create([
        'company_id' => $company->id,
        'name' => 'R'.uniqid(),
        'permissions' => $permissions,
    ]);

    return User::factory()->create(['company_id' => $company->id, 'role_id' => $role->id]);
}

test('guests are redirected to login', function () {
    $this->get('/master-data')->assertRedirect('/login');
});

test('users without permission cannot open admin pages', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company))->get('/master-data')->assertForbidden();
    $this->actingAs(makeUser($company))->get('/roles')->assertForbidden();
});

test('admin can add departments and positions under a department', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    Livewire::test(MasterData::class)
        ->set('departmentName', 'Finance')->call('addDepartment')->assertHasNoErrors();

    $dept = Department::first();
    expect($dept->company_id)->toBe($company->id);

    Livewire::test(MasterData::class)
        ->set('selectedDepartmentId', $dept->id)->set('positionName', 'Accountant')
        ->call('addPosition')->assertHasNoErrors();

    expect(Position::first()->department_id)->toBe($dept->id);
});

test('a position cannot be added to another company department', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $foreign = Department::withoutGlobalScopes()->create(['company_id' => $b->id, 'name' => 'Secret']);

    $this->actingAs(makeUser($a, ['master-data.manage']));

    Livewire::test(MasterData::class)
        ->set('selectedDepartmentId', $foreign->id)->set('positionName', 'Spy')
        ->call('addPosition')->assertHasErrors('selectedDepartmentId');

    expect(Position::withoutGlobalScopes()->count())->toBe(0);
});

test('master data is isolated per company', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    Department::withoutGlobalScopes()->create(['company_id' => $b->id, 'name' => 'Other']);

    $this->actingAs(makeUser($a, ['master-data.manage']));
    expect(Department::count())->toBe(0);
});

test('custom roles can be created but system roles and used roles cannot be deleted', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $user = makeUser($company, ['roles.manage']);
    $this->actingAs($user);

    Livewire::test(RoleManager::class)
        ->set('name', 'Recruiter')->set('permissions', ['employees.view'])
        ->call('save')->assertHasNoErrors();

    $custom = Role::where('name', 'Recruiter')->first();
    expect($custom->permissions)->toBe(['employees.view']);

    Livewire::test(RoleManager::class)->set('name', 'X')->set('permissions', ['bogus'])
        ->call('save')->assertHasErrors('permissions.0');

    User::factory()->create(['company_id' => $company->id, 'role_id' => $custom->id]);
    Livewire::test(RoleManager::class)->call('delete', $custom->id);
    expect(Role::where('name', 'Recruiter')->exists())->toBeTrue();
});

test('departments and grades get automatic codes in sequence per company', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $this->actingAs(makeUser($a, ['master-data.manage']));

    Livewire::test(MasterData::class)->set('departmentName', 'Finance')->call('addDepartment');
    Livewire::test(MasterData::class)->set('departmentName', 'Sales')->call('addDepartment');
    Livewire::test(MasterData::class)
        ->set('gradeName', 'Junior')->set('gradeLevel', 1)->call('addGrade')->assertHasNoErrors();

    expect(Department::orderBy('id')->pluck('code')->all())->toBe(['DEP-001', 'DEP-002']);
    expect(\App\Models\Grade::first()->code)->toBe('GR-001');

    // Company B starts its own sequence.
    Department::withoutGlobalScopes()->create(['company_id' => $b->id, 'name' => 'Other']);
    expect(Department::withoutGlobalScopes()->where('company_id', $b->id)->first()->code)->toBe('DEP-001');
});

test('grades need a unique name and level within the company', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    Livewire::test(MasterData::class)
        ->set('gradeName', 'Junior')->set('gradeLevel', 1)->call('addGrade')->assertHasNoErrors();

    Livewire::test(MasterData::class)
        ->set('gradeName', 'Junior')->set('gradeLevel', 2)->call('addGrade')->assertHasErrors('gradeName');

    Livewire::test(MasterData::class)
        ->set('gradeName', 'Mid')->set('gradeLevel', 1)->call('addGrade')->assertHasErrors('gradeLevel');

    expect(\App\Models\Grade::count())->toBe(1);
});

test('a position stores its code, default grade and status, and Save & Add Another keeps the modal open', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    Livewire::test(MasterData::class)->set('departmentName', 'Technology')->call('addDepartment');
    $dept = Department::first();
    Livewire::test(MasterData::class)
        ->set('gradeName', 'Senior Specialist')->set('gradeLevel', 4)->call('addGrade');
    $grade = \App\Models\Grade::first();

    Livewire::test(MasterData::class)
        ->call('openPosition')
        ->set('selectedDepartmentId', $dept->id)
        ->set('positionName', 'Senior Software Engineer')
        ->set('positionCode', 'POS-SSE-04')
        ->set('positionGradeId', $grade->id)
        ->call('addPositionAndAddAnother')
        ->assertHasNoErrors()
        ->assertSet('showPositionModal', true)
        ->assertSet('positionName', '');

    $position = Position::first();
    expect($position->code)->toBe('POS-SSE-04')
        ->and($position->grade_id)->toBe($grade->id)
        ->and($position->is_active)->toBeTrue();

    // A blank code is generated, and a duplicate code is rejected.
    Livewire::test(MasterData::class)
        ->set('selectedDepartmentId', $dept->id)->set('positionName', 'Analyst')
        ->call('addPosition')->assertHasNoErrors()->assertSet('showPositionModal', false);
    expect(Position::where('name', 'Analyst')->value('code'))->toBe('POS-002');

    Livewire::test(MasterData::class)
        ->set('selectedDepartmentId', $dept->id)->set('positionName', 'Clone')->set('positionCode', 'POS-SSE-04')
        ->call('addPosition')->assertHasErrors('positionCode');
});

test('theme is read from the users own company only', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A', 'theme_primary' => '#111111']);
    $b = Company::create(['name' => 'B', 'code' => 'B', 'theme_primary' => '#222222']);

    $this->actingAs(makeUser($a))->get('/theme.css')->assertOk()->assertHeader('content-type', 'text/css; charset=UTF-8')
        ->assertSee('#111111')->assertDontSee('#222222');
    // Pages link the stylesheet and carry no inline style.
    $this->get('/')->assertSee('/theme.css', false)->assertDontSee('style="', false);
});
