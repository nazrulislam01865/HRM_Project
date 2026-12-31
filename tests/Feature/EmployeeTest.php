<?php

use App\Livewire\EmployeeDirectory;
use App\Livewire\EmployeeForm;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDraft;
use App\Models\HrDocument;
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

    $draft = EmployeeDraft::firstOrFail();
    expect($draft->label)->toBe('Sara')->and($draft->data['departmentId'])->toBe($dept->id);
    expect(Employee::count())->toBe(0);

    test()->get('/employees/create')->assertSee('Saved drafts');

    // Opening the draft fills the form back in.
    Livewire::withQueryParams(['draft' => $draft->id])->test(EmployeeForm::class)
        ->assertSet('firstName', 'Sara')->assertSet('departmentId', $dept->id)->assertSet('draftId', $draft->id)
        ->set(validEmployee($dept, $pos))->call('save')->assertHasNoErrors();

    expect(Employee::count())->toBe(1)->and(EmployeeDraft::count())->toBe(0);
});

test('a draft can be deleted', function () {
    [$company] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));
    Livewire::test(EmployeeForm::class)->set('workEmail', 'x@y.com')->call('saveDraft');
    $draft = EmployeeDraft::firstOrFail();
    expect($draft->label)->toBe('x@y.com');

    Livewire::test(EmployeeForm::class)->call('deleteDraft', $draft->id);
    expect(EmployeeDraft::count())->toBe(0);
});

test('a work email already used by another employee is refused, whatever its case', function () {
    [$company, $dept, $pos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));
    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->call('save')->assertHasNoErrors();

    $dup = ['workEmail' => '  SARA@Example.com '] + validEmployee($dept, $pos);
    Livewire::test(EmployeeForm::class)->set($dup)->call('save')->assertHasErrors('workEmail')->assertSee('already belongs to Sara Khan');
    // Checked as soon as the field is left, too.
    Livewire::test(EmployeeForm::class)->set('workEmail', 'sara@example.com')->assertHasErrors('workEmail');
    expect(Employee::count())->toBe(1);
});

test('employee names may not contain numbers or symbols', function () {
    [$company, $dept, $pos] = companyWithStructure();
    test()->actingAs(makeUser($company, ['employees.manage']));

    foreach (['Sara2', 'Sara@', 'S#ra', '123'] as $bad) {
        Livewire::test(EmployeeForm::class)->set(['firstName' => $bad] + validEmployee($dept, $pos))->call('save')->assertHasErrors('firstName');
    }
    Livewire::test(EmployeeForm::class)->set(['lastName' => 'Khan_1'] + validEmployee($dept, $pos))->call('save')->assertHasErrors('lastName');
    Livewire::test(EmployeeForm::class)->set(['firstName' => 'Anne-Marie', 'lastName' => "O'Brien"] + validEmployee($dept, $pos))->call('save')->assertHasNoErrors();
});

test('directory filters by on-site, remote, hybrid and on leave', function () {
    [$company, $dept, $pos] = companyWithStructure();
    foreach ([['Ona', 'Office', 'active'], ['Remy', 'Remote', 'active'], ['Hyde', 'Hybrid', 'active'], ['Lena', 'Office', 'on_leave']] as $i => [$name, $arr, $status]) {
        Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id, 'employee_code' => 'EMP-00'.($i + 1), 'display_name' => $name, 'work_email' => "$name@x.com",
            'department_id' => $dept->id, 'position_id' => $pos->id, 'join_date' => '2025-01-01', 'work_country' => 'India',
            'office_city' => 'X', 'employment_type' => 'Permanent', 'work_arrangement' => $arr, 'status' => $status,
        ]);
    }
    test()->actingAs(makeUser($company, ['employees.view']));

    $c = Livewire::test(EmployeeDirectory::class);
    $c->call('setChip', 'remote')->assertSee('Remy')->assertDontSee('Ona')->assertDontSee('Hyde');
    $c->call('setChip', 'onsite')->assertSee('Ona')->assertSee('Lena')->assertDontSee('Remy');
    $c->call('setChip', 'on_leave')->assertSee('Lena')->assertDontSee('Ona');
    $c->call('setChip', 'all')->set('arrangement', 'Hybrid')->assertSee('Hyde')->assertDontSee('Remy');
});

test('documents ticked while adding an employee are reviewed in the form first, then sent with the employee', function () {
    Mail::fake();
    [$company, $dept, $pos] = companyWithStructure();
    $nda = makeTemplate($company, 'NDA');
    $handbook = makeTemplate($company, 'Handbook');
    $offer = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'Offer', 'category' => 'Offer letter', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true, 'content' => '<p>Dear {{employee_name}}, salary {{salary_amount}}.</p>',
        'footer' => ['left' => '{{company_name}}', 'center' => '', 'right' => 'Page {{page}} of {{pages}}']]);
    $archived = makeTemplate($company, 'Old policy');
    $archived->update(['archived_at' => now()]);
    withoutApproval($company, 'onboarding');
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->set('documentIds', [(string) $archived->id])
        ->call('save')->assertHasErrors('documentIds.0');

    $form = Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->set('documentIds', [(string) $nda->id, (string) $offer->id]);
    // Not reviewed yet: nothing is created, and the first unreviewed document opens for review.
    $form->call('save')->assertHasErrors('documentIds')->assertSet('reviewingId', $nda->id);
    expect(Employee::count())->toBe(0);
    $form->call('confirmReview')->assertHasNoErrors();

    // The offer needs a salary only HR can type; the employee's name comes from the form.
    $form->call('reviewDocument', $offer->id)->assertSet('reviewValues.employee_name', 'Sara Khan')->assertSee('Review: Offer')
        ->call('confirmReview')->assertHasErrors('reviewValues.salary_amount')
        ->set('reviewValues.salary_amount', '90,000')->set('reviewSignature', false)->call('confirmReview')->assertHasNoErrors()
        ->assertSet('reviewingId', null)->assertSet('docReview.'.$offer->id.'.typed', ['salary_amount' => '90,000']);

    $form->call('save')->assertHasNoErrors()->assertRedirect(route('employees'));
    $employee = Employee::first();
    $sent = $employee->documents()->orderBy('title')->get();
    expect($sent->pluck('title')->all())->toBe(['NDA', 'Offer'])
        ->and($sent[1]->content)->toContain('Dear Sara Khan, salary 90,000.')
        ->and($sent[1]->requires_signature)->toBeFalse()
        ->and($sent[1]->footer)->toBe(['left' => 'A', 'center' => '', 'right' => 'Page {{page}} of {{pages}}'])
        ->and(session('status'))->toContain('2 documents sent for acknowledgment: NDA, Offer');
    expect($handbook->fresh())->not->toBeNull();
});
test('office city is chosen from the cities of the work country', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['employees.manage']));

    $c = Livewire::test(EmployeeForm::class)->set('workCountry', 'Bangladesh')
        ->assertSee('Chattogram')->assertDontSee('Shanghai')->set('officeCity', 'Dhaka')
        ->set('workCountry', 'China')->assertSet('officeCity', '')->assertSee('Shanghai')
        ->set('officeCity', 'Dhaka')->call('save')->assertHasErrors('officeCity');
    $c->set('workCountry', 'Other')->set('officeCity', 'Doha')->call('save')->assertHasNoErrors('officeCity');
});
