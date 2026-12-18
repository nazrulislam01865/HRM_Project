<?php

use App\Livewire\DocumentLibrary;
use App\Livewire\DocumentTypes;
use App\Livewire\Grades;
use App\Livewire\MasterData;
use App\Livewire\RoleAssignment;
use App\Livewire\RoleManager;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\DocumentCategory;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Grade;
use App\Models\HrDocument;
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
    $super = Role::ensureDefaults($company->id);
    $user = User::factory()->create(['company_id' => $company->id, 'role_id' => $super->id]);
    $this->actingAs($user);

    Livewire::test(RoleManager::class)->call('openCreate')->set('name', 'Recruiter')->call('create')
        ->assertHasNoErrors()->assertRedirect();
    $custom = Role::where('name', 'Recruiter')->first();
    expect($custom->code)->toBe('RECRUITER')->and($custom->permissions)->toBe([]);

    // A role nobody uses (and without "prevent deletion") can be deleted; used or system roles cannot.
    User::factory()->create(['company_id' => $company->id, 'role_id' => $custom->id]);
    Livewire::test(RoleManager::class)->call('delete', $custom->id);
    expect(Role::where('name', 'Recruiter')->exists())->toBeTrue();
    $spare = Role::create(['company_id' => $company->id, 'name' => 'Spare', 'permissions' => []]);
    Livewire::test(RoleManager::class)->call('delete', $spare->id);
    expect(Role::where('name', 'Spare')->exists())->toBeFalse();

    // Someone who is not a Super Admin cannot create roles.
    $this->actingAs(makeUser($company, ['roles.view']));
    Livewire::test(RoleManager::class)->call('openCreate')->assertForbidden();
});

test('departments and grades get automatic codes in sequence per company', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $this->actingAs(makeUser($a, ['master-data.manage']));

    Livewire::test(MasterData::class)->set('departmentName', 'Finance')->call('addDepartment');
    Livewire::test(MasterData::class)->set('departmentName', 'Sales')->call('addDepartment');
    Livewire::test(Grades::class)
        ->set('gradeName', 'Junior')->set('gradeLevel', 1)->call('addGrade')->assertHasNoErrors();

    expect(Department::orderBy('id')->pluck('code')->all())->toBe(['DEP-001', 'DEP-002']);
    expect(Grade::first()->code)->toBe('GR-001');

    // Company B starts its own sequence.
    Department::withoutGlobalScopes()->create(['company_id' => $b->id, 'name' => 'Other']);
    expect(Department::withoutGlobalScopes()->where('company_id', $b->id)->first()->code)->toBe('DEP-001');
});

test('grades need a unique name and level within the company', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    Livewire::test(Grades::class)
        ->set('gradeName', 'Junior')->set('gradeLevel', 1)->call('addGrade')->assertHasNoErrors();

    Livewire::test(Grades::class)
        ->set('gradeName', 'Junior')->set('gradeLevel', 2)->call('addGrade')->assertHasErrors('gradeName');

    Livewire::test(Grades::class)
        ->set('gradeName', 'Mid')->set('gradeLevel', 1)->call('addGrade')->assertHasErrors('gradeLevel');

    expect(Grade::count())->toBe(1);
});

test('a position stores its code, default grade and status, and Save & Add Another keeps the modal open', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    Livewire::test(MasterData::class)->set('departmentName', 'Technology')->call('addDepartment');
    $dept = Department::first();
    Livewire::test(Grades::class)
        ->set('gradeName', 'Senior Specialist')->set('gradeLevel', 4)->call('addGrade');
    $grade = Grade::first();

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

test('a department can be added with a custom code, parent and description, and Save & Add Another keeps the modal open', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    $component = Livewire::test(MasterData::class)->call('openDepartment')->assertSet('departmentCode', 'DEP-001');
    $component->set('departmentName', 'Technology')->set('departmentCode', 'DEPT-TECH')
        ->call('addDepartmentAndAddAnother')->assertHasNoErrors()
        ->assertSet('showDepartmentModal', true)->assertSet('departmentName', '');

    $tech = Department::where('code', 'DEPT-TECH')->firstOrFail();

    Livewire::test(MasterData::class)->call('openDepartment')
        ->set('departmentName', 'Research')->set('departmentCode', 'DEPT-RND')
        ->set('parentDepartmentId', $tech->id)->set('departmentDescription', 'New products')
        ->call('addDepartment')->assertHasNoErrors()->assertSet('showDepartmentModal', false);

    $rnd = Department::where('code', 'DEPT-RND')->firstOrFail();
    expect($rnd->parent_id)->toBe($tech->id)->and($rnd->description)->toBe('New products');

    // Duplicate code or name is rejected.
    Livewire::test(MasterData::class)->call('openDepartment')
        ->set('departmentName', 'Other')->set('departmentCode', 'DEPT-RND')->call('addDepartment')->assertHasErrors('departmentCode');
    Livewire::test(MasterData::class)->call('openDepartment')
        ->set('departmentName', 'Technology')->call('addDepartment')->assertHasErrors('departmentName');
});

test('a department cannot be moved under its own sub-department or deleted while in use', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    $parent = Department::create(['name' => 'Parent']);
    $child = Department::create(['name' => 'Child', 'parent_id' => $parent->id]);

    Livewire::test(MasterData::class)->call('openDepartment', $parent->id)
        ->set('parentDepartmentId', $child->id)->call('addDepartment')->assertHasErrors('parentDepartmentId');

    Livewire::test(MasterData::class)->call('deleteDepartment', $parent->id);
    expect(Department::whereKey($parent->id)->exists())->toBeTrue();

    Livewire::test(MasterData::class)->call('deleteDepartment', $child->id);
    expect(Department::whereKey($child->id)->exists())->toBeFalse();
});

test('the master list filters by grade and department and shows the summary', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    $tech = Department::create(['name' => 'Technology']);
    $hr = Department::create(['name' => 'People Ops']);
    $g1 = Grade::create(['name' => 'Executive', 'level' => 1]);
    $g4 = Grade::create(['name' => 'Senior', 'level' => 4]);
    Position::create(['department_id' => $tech->id, 'name' => 'CTO', 'grade_id' => $g1->id]);
    Position::create(['department_id' => $tech->id, 'name' => 'Senior Engineer', 'grade_id' => $g4->id]);
    Position::create(['department_id' => $hr->id, 'name' => 'HR Partner', 'grade_id' => $g4->id]);

    Livewire::test(MasterData::class)
        ->set('expanded', [$tech->id])
        ->assertSee('Grade 1 - Grade 4')->assertSee('CTO', false)->assertSee('Technology')->assertSee('People Ops')
        ->set('filterGradeId', $g1->id)->assertSee('CTO')->assertDontSee('Senior Engineer')->assertDontSee('HR Partner')
        ->set('filterGradeId', null)->set('filterDepartmentId', $hr->id)->set('expanded', [$hr->id, $tech->id])->assertSee('HR Partner')->assertDontSee('Senior Engineer');
});

test('a position in use cannot be deleted, an unused one can', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['master-data.manage']));

    $dept = Department::create(['name' => 'Technology']);
    $used = Position::create(['department_id' => $dept->id, 'name' => 'Engineer']);
    $free = Position::create(['department_id' => $dept->id, 'name' => 'Intern']);
    Employee::create([
        'company_id' => $company->id, 'employee_code' => 'EMP-001', 'display_name' => 'A B', 'work_email' => 'ab@x.test',
        'department_id' => $dept->id, 'position_id' => $used->id, 'join_date' => now(), 'work_country' => 'Bangladesh',
        'office_city' => 'Dhaka', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'work_phone' => '1', 'status' => 'active',
    ]);

    Livewire::test(MasterData::class)->call('deletePosition', $used->id)->call('deletePosition', $free->id);
    expect(Position::whereKey($used->id)->exists())->toBeTrue()->and(Position::whereKey($free->id)->exists())->toBeFalse();
});

test('master data screens are protected by the master-data permission', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);

    foreach (['/grades', '/document-types'] as $url) {
        $this->actingAs(makeUser($company))->get($url)->assertForbidden();
        $this->actingAs(makeUser($company, ['master-data.manage']))->get($url)->assertOk();
    }
});

test('document types can be added, renamed with their templates following, and are used by the library', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $user = makeUser($company, ['master-data.manage', 'documents.manage']);
    $this->actingAs($user);

    Livewire::test(DocumentTypes::class)
        ->call('openModal')->set('name', 'NDA')->call('save')->assertHasNoErrors();
    Livewire::test(DocumentTypes::class)
        ->call('openModal')->set('name', 'NDA')->call('save')->assertHasErrors('name');

    HrDocument::create([
        'company_id' => $company->id, 'title' => 'Mutual NDA', 'category' => 'NDA', 'version' => '1.0', 'source' => 'text', 'content' => 'x',
    ]);

    $category = DocumentCategory::where('name', 'NDA')->firstOrFail();
    Livewire::test(DocumentTypes::class)->call('delete', $category->id);
    expect(DocumentCategory::whereKey($category->id)->exists())->toBeTrue(); // still used

    Livewire::test(DocumentTypes::class)
        ->call('openModal', $category->id)->set('name', 'Confidentiality agreement')->call('save')->assertHasNoErrors();
    expect(HrDocument::first()->category)->toBe('Confidentiality agreement');

    Livewire::test(DocumentLibrary::class)->assertSee('Confidentiality agreement');
});

test('a role assignment updates the employee, keeps history and prefills the grade from the position', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['employees.manage']));

    $dept = Department::create(['name' => 'Technology']);
    $other = Department::create(['name' => 'Finance']);
    $g4 = Grade::create(['name' => 'Senior', 'level' => 4]);
    $g3 = Grade::create(['name' => 'Lead', 'level' => 3]);
    $pos = Position::create(['department_id' => $dept->id, 'name' => 'Engineer', 'grade_id' => $g4->id]);
    $finPos = Position::create(['department_id' => $other->id, 'name' => 'Accountant']);

    $make = fn ($code, $name) => Employee::create([
        'company_id' => $company->id, 'employee_code' => $code, 'display_name' => $name, 'work_email' => strtolower($code).'@x.test',
        'department_id' => $other->id, 'position_id' => $finPos->id,
        'join_date' => now(), 'work_country' => 'Bangladesh', 'office_city' => 'Dhaka', 'employment_type' => 'Permanent',
        'work_arrangement' => 'Office', 'work_phone' => '1', 'status' => 'active',
    ]);
    $emp = $make('EMP-001', 'Li Wei');
    $boss = $make('EMP-002', 'Boss Person');
    $boss->update(['department_id' => $dept->id, 'position_id' => $pos->id]); // a line manager comes from the same department

    $c = Livewire::test(RoleAssignment::class)
        ->set('employeeId', $emp->id)->call('setAction', 'promotion')
        ->set('departmentId', $dept->id)->set('positionId', $pos->id)
        ->assertSet('gradeId', $g4->id)               // auto-filled from the position default
        ->set('gradeId', $g3->id)                     // editable for an increment
        ->set('managerId', $boss->id)->set('remarks', 'Annual promotion')
        ->call('save')->assertHasNoErrors();

    $emp->refresh();
    expect($emp->department_id)->toBe($dept->id)->and($emp->position_id)->toBe($pos->id)
        ->and($emp->grade_id)->toBe($g3->id)->and($emp->reporting_manager_id)->toBe($boss->id);

    $row = EmployeeAssignment::firstOrFail();
    expect($row->action_type)->toBe('promotion')->and($row->after['grade'])->toBe('Grade 3')
        ->and($row->before['position'])->toBe('Accountant');
    expect(AuditLog::where('event', 'Promotion assignment saved')->exists())->toBeTrue();

    // A position from another department, or a loop in the reporting line, is rejected.
    Livewire::test(RoleAssignment::class)
        ->set('employeeId', $emp->id)->set('departmentId', $dept->id)->set('positionId', $finPos->id)->set('gradeId', $g3->id)
        ->call('save')->assertHasErrors('positionId');

    Livewire::test(RoleAssignment::class)
        ->set('employeeId', $boss->id)->set('departmentId', $dept->id)->set('positionId', $pos->id)->set('gradeId', $g3->id)
        ->set('managerId', $emp->id)->call('save')->assertHasErrors('managerId');
});

test('role assignment is limited to people who can manage employees', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company))->get('/role-assignments')->assertForbidden();
    $this->actingAs(makeUser($company, ['employees.manage']))->get('/role-assignments')->assertOk()->assertSee('Live Reporting Preview');
});
