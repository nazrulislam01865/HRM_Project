<?php

use App\Livewire\EmployeeDirectory;
use App\Livewire\EmployeeForm;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Livewire\Livewire;

function companyWithStructure(string $code = 'A'): array
{
    $company = Company::create(['name' => $code, 'code' => $code]);
    $dept = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Finance']);
    $other = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'People']);
    $pos = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'Accountant']);
    $otherPos = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $other->id, 'name' => 'Recruiter']);

    return [$company, $dept, $pos, $otherPos];
}

function validEmployee(Department $dept, Position $pos): array
{
    return [
        'firstName' => 'Sara', 'lastName' => 'Khan', 'workPhone' => '+8801700000000', 'workEmail' => 'sara@example.com', 'departmentId' => $dept->id,
        'positionId' => $pos->id, 'joinDate' => '2026-01-05', 'workCountry' => 'Bangladesh', 'officeCity' => 'Dhaka',
    ];
}

test('employee is created with a position from the chosen department', function () {
    [$company, $dept, $pos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->call('save')->assertHasNoErrors();

    $e = Employee::first();
    expect($e->employee_code)->toBe('EMP-001')->and($e->position_id)->toBe($pos->id)->and($e->status)->toBe('active');
});

test('a position from a different department is rejected', function () {
    [$company, $dept, , $otherPos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $otherPos))->call('save')->assertHasErrors('positionId');
    expect(Employee::count())->toBe(0);
});

test('changing the department clears the selected position', function () {
    [$company, $dept, $pos, $otherPos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)
        ->set('departmentId', $dept->id)->set('positionId', $pos->id)
        ->set('departmentId', $otherPos->department_id)->assertSet('positionId', null);
});

test('department and position from another company are rejected', function () {
    [$a] = companyWithStructure('A');
    [, $deptB, $posB] = companyWithStructure('B');
    test()->actingAs(makeUser($a, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($deptB, $posB))->call('save')
        ->assertHasErrors(['departmentId', 'positionId']);
});

test('inactive departments are rejected', function () {
    [$company, $dept, $pos] = companyWithStructure();
    $dept->update(['is_active' => false]);
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->call('save')->assertHasErrors('departmentId');
});

test('future join date makes the employee pre-join and email must be unique per company', function () {
    [$company, $dept, $pos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));
    $data = validEmployee($dept, $pos) + [];
    $data['joinDate'] = now()->addMonth()->toDateString();

    Livewire::test(EmployeeForm::class)->set($data)->call('save')->assertHasNoErrors();
    expect(Employee::first()->status)->toBe('pre_join');

    Livewire::test(EmployeeForm::class)->set($data)->call('save')->assertHasErrors('workEmail');
});

test('view-only users can list employees but cannot open the add form', function () {
    [$company] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.view']));

    test()->get('/employees')->assertOk();
    test()->get('/employees/create')->assertForbidden();
});

test('directory only shows the own company and filters by department', function () {
    [$a, $dept, $pos] = companyWithStructure('A');
    [$b, $deptB, $posB] = companyWithStructure('B');
    foreach ([[$a, $dept, $pos, 'Alice'], [$b, $deptB, $posB, 'Bob']] as [$c, $d, $p, $n]) {
        Employee::withoutGlobalScopes()->create([
            'company_id' => $c->id, 'employee_code' => 'EMP-001', 'display_name' => $n, 'work_email' => "$n@x.com",
            'department_id' => $d->id, 'position_id' => $p->id, 'join_date' => '2025-01-01', 'work_country' => 'India',
            'office_city' => 'X', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active',
        ]);
    }
    test()->actingAs(makeUser($a, ['employees.view']));

    Livewire::test(EmployeeDirectory::class)->assertSee('Alice')->assertDontSee('Bob')
        ->set('departmentId', $dept->id)->assertSee('Alice')
        ->set('search', 'zzz')->assertDontSee('Alice');
});

test('directory shows contact number with copy buttons, links names to profiles and drops the work location column', function () {
    [$company, $dept, $pos] = companyWithStructure();
    $e = Employee::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'employee_code' => 'EMP-001', 'display_name' => 'Alice Rahman', 'work_email' => 'alice@x.com',
        'department_id' => $dept->id, 'position_id' => $pos->id, 'join_date' => '2025-01-01', 'work_country' => 'India',
        'office_city' => 'Pune', 'employment_type' => 'Permanent', 'work_arrangement' => 'Remote', 'work_phone' => '+8801711111111', 'status' => 'active',
    ]);
    test()->actingAs(makeUser($company, ['employees.view', 'employees.manage']));

    Livewire::test(EmployeeDirectory::class)
        ->assertSee('Contact Number')->assertDontSee('Work Location')
        ->assertSee('+8801711111111')->assertSee('Copy employee ID', false)->assertSee('Copy contact number', false)
        ->assertSee(route('employees.show', $e), false)
        ->call('setChip', 'remote')->assertSee('Alice Rahman')
        ->call('setChip', 'on_leave')->assertDontSee('Alice Rahman')
        ->call('setChip', 'all')->call('setLayout', 'grid')->assertSee('Alice Rahman')
        ->call('export')->assertFileDownloaded('employee-directory-'.now()->format('Ymd').'.csv');
});

test('add employee can be saved as a draft, continued later and the draft is removed once the employee is added', function () {
    [$company, $dept, $pos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));

    // A draft needs no required fields.
    Livewire::test(EmployeeForm::class)->set('firstName', 'Sara')->set('departmentId', $dept->id)
        ->call('saveDraft')->assertHasNoErrors();

    $draft = \App\Models\EmployeeDraft::firstOrFail();
    expect($draft->label)->toBe('Sara')->and($draft->data['departmentId'])->toBe($dept->id);
    expect(Employee::count())->toBe(0);

    test()->get('/employees/create')->assertSee('Saved drafts');

    // Opening the draft fills the form back in.
    Livewire::withQueryParams(['draft' => $draft->id])->test(EmployeeForm::class)
        ->assertSet('firstName', 'Sara')->assertSet('departmentId', $dept->id)->assertSet('draftId', $draft->id)
        ->set(validEmployee($dept, $pos))->call('save')->assertHasNoErrors();

    expect(Employee::count())->toBe(1)->and(\App\Models\EmployeeDraft::count())->toBe(0);
});

test('a draft can be deleted', function () {
    [$company] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));
    Livewire::test(EmployeeForm::class)->set('workEmail', 'x@y.com')->call('saveDraft');
    $draft = \App\Models\EmployeeDraft::firstOrFail();
    expect($draft->label)->toBe('x@y.com');

    Livewire::test(EmployeeForm::class)->call('deleteDraft', $draft->id);
    expect(\App\Models\EmployeeDraft::count())->toBe(0);
});
