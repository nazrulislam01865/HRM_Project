<?php

use App\Livewire\ProfileChangeReview;
use App\Livewire\ProfileEdit;
use App\Livewire\ProfileView;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use Livewire\Livewire;

function employeeFor($user, $company, string $code = 'EMP-001'): Employee
{
    $dept = App\Models\Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'D'.uniqid()]);
    $pos = App\Models\Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'P']);

    return Employee::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'employee_code' => $code, 'display_name' => 'Li Wei', 'work_email' => uniqid().'@x.com',
        'department_id' => $dept->id, 'position_id' => $pos->id, 'join_date' => '2025-01-01', 'work_country' => 'China',
        'office_city' => 'Shanghai', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active',
        'user_id' => $user?->id,
    ]);
}

$personal = [
    'full_legal_name' => 'Li Wei', 'personal_email' => 'li@example.org', 'personal_phone' => '+861', 'present_street' => 'S',
    'present_city' => 'C', 'present_country' => 'CN', 'perm_street' => 'S', 'perm_city' => 'C', 'perm_country' => 'CN',
    'emergency_name' => 'N', 'emergency_relationship' => 'R', 'emergency_phone' => '+862',
];

test('an employee sees only their own profile; HR sees all; others are blocked', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $mine = employeeFor($me, $company, 'EMP-001');
    $theirs = employeeFor(null, $company, 'EMP-002');

    test()->actingAs($me)->get("/employees/{$mine->id}")->assertOk();
    test()->get("/employees/{$theirs->id}")->assertForbidden();
    test()->get('/my-profile')->assertRedirect("/employees/{$mine->id}");

    test()->actingAs(makeUser($company, ['employees.manage']))->get("/employees/{$theirs->id}")->assertOk();
    test()->get("/employees/{$mine->id}/edit")->assertForbidden();
});

test('profile of another company is not reachable', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $other = employeeFor(null, $b);

    test()->actingAs(makeUser($a, ['employees.manage']))->get("/employees/{$other->id}")->assertNotFound();
});

test('the employee completes each section and submits', function () use ($personal) {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee]);
    $c->call('submitProfile')->assertHasErrors('submit');

    $c->set('data', $personal + array_fill_keys(array_keys(array_merge(...array_values(config('profile.sections')))), ''))
        ->call('saveAndContinue')->assertHasNoErrors()->assertSet('tab', 'education');
    $c->call('saveAndContinue')->assertSet('tab', 'employment');
    $c->call('saveAndContinue')->assertSet('tab', 'documents');
    $c->call('saveAndContinue')->assertHasErrors('idDocument');

    $c->set('idDocument', Illuminate\Http\UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'))
        ->call('saveAndContinue')->assertHasNoErrors();
    $c->call('submitProfile')->assertHasNoErrors();

    $employee->refresh();
    expect($employee->profile->submitted_at)->not->toBeNull()->and($employee->onboardingPercent())->toBe(100);
});

test('required personal fields are enforced when saving the section', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('data.full_legal_name', '')
        ->call('saveAndContinue')->assertHasErrors(['data.full_legal_name', 'data.personal_email']);
});

test('a bad ID document type is rejected', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('tab', 'documents')
        ->set('idDocument', Illuminate\Http\UploadedFile::fake()->create('x.exe', 10))->call('saveDraft')
        ->assertHasErrors('idDocument');
});

test('after submission changes become a request that HR approves per field', function () use ($personal) {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $employee->profileRecord()->update(['data' => $personal, 'submitted_at' => now()]);
    test()->actingAs($me);

    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('data.present_city', 'Beijing');
    $c->call('saveAndContinue')->assertHasErrors('reason');
    $c->set('reason', 'Moved')->call('saveAndContinue')->assertHasNoErrors();

    expect($employee->fresh()->profile->data['present_city'])->toBe('C');
    $request = ProfileChangeRequest::first();
    expect($request->status)->toBe('pending')->and($employee->fresh()->profileStatus())->toBe('Change awaiting HR');

    test()->actingAs(makeUser($company, ['profile-changes.review']));
    Livewire::test(ProfileChangeReview::class)->call('decide', $request->id, 'approved')->assertHasErrors('selected.'.$request->id);
    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['present_city']])->call('decide', $request->id, 'approved');

    expect($employee->fresh()->profile->data['present_city'])->toBe('Beijing')
        ->and($request->fresh()->status)->toBe('approved')
        ->and($me->notifications()->count())->toBe(1);
});

test('rejecting a change leaves the profile untouched', function () use ($personal) {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    $employee->profileRecord()->update(['data' => $personal, 'submitted_at' => now()]);
    $request = ProfileChangeRequest::create(['company_id' => $company->id, 'employee_id' => $employee->id, 'reason' => 'r',
        'changes' => [['key' => 'present_city', 'label' => 'City', 'current' => 'C', 'requested' => 'Z', 'decision' => 'pending']]]);
    test()->actingAs(makeUser($company, ['profile-changes.review']));

    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['present_city']])->set('comment.'.$request->id, 'Please redo.')->call('decide', $request->id, 'rejected');

    expect($employee->fresh()->profile->data['present_city'])->toBe('C')->and($request->fresh()->status)->toBe('rejected');
});

test('users without the review permission cannot open the review or checklist pages', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['profile.self']));
    test()->get('/profile-changes')->assertForbidden();
    test()->get('/onboarding')->assertForbidden();
});



