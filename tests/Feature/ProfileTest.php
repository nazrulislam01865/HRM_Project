<?php

use App\Livewire\ProfileChangeReview;
use App\Livewire\ProfileEdit;
use App\Livewire\ProfileView;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\ProfileChangeRequest;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function employeeFor($user, $company, string $code = 'EMP-001'): Employee
{
    $dept = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'D'.uniqid()]);
    $pos = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'P']);

    return Employee::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'employee_code' => $code, 'display_name' => 'Li Wei', 'work_email' => uniqid().'@x.com',
        'department_id' => $dept->id, 'position_id' => $pos->id, 'join_date' => '2025-01-01', 'work_country' => 'China',
        'office_city' => 'Shanghai', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active',
        'user_id' => $user?->id,
    ]);
}

$personal = [
    'full_legal_name' => 'Li Wei', 'personal_email' => 'li@example.org', 'personal_phone' => '+8613800000001', 'present_street' => 'S',
    'present_city' => 'C', 'present_country' => 'CN', 'perm_street' => 'S', 'perm_city' => 'C', 'perm_country' => 'CN',
    'emergency_name' => 'N', 'emergency_relationship' => 'R', 'emergency_phone' => '+8613800000002',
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
    // An empty tab needs the "nothing to add" tick, so a skipped tab is a choice, not an accident.
    $c->call('saveAndContinue')->assertHasErrors('noEducation')->assertSet('tab', 'education');
    $c->set('noEducation', true)->call('saveAndContinue')->assertSet('tab', 'employment');
    $c->set('noEmployment', true)->call('saveAndContinue')->assertSet('tab', 'documents');
    $c->call('saveAndContinue')->assertHasErrors('idDocument');

    $c->set('idDocument', UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'))
        ->call('saveAndContinue')->assertHasErrors(['idType', 'idNumber']);
    $c->set('idType', 'NID')->set('idNumber', '1990 1234-567')
        ->set('idDocument', UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'))
        ->call('saveAndContinue')->assertHasNoErrors();
    expect($employee->fresh()->profile->id_document_type)->toBe('NID');
    $c->call('submitProfile')->assertHasNoErrors();

    $employee->refresh();
    // Every section is complete, but no HR document is assigned yet, so onboarding is not 100%.
    $sections = $employee->sectionProgress();
    expect($employee->profile->submitted_at)->not->toBeNull()
        ->and($sections['personal']['percent'])->toBe(100)->and($sections['education']['note'])->toBe('Nothing to add')
        ->and($sections['documents']['percent'])->toBe(100)->and($sections['hr_documents']['note'])->toBe('None assigned yet')
        ->and($employee->onboardingSteps()['Accept HR documents'])->toBeFalse()
        ->and($employee->onboardingPercent())->toBeLessThan(100);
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
        ->set('idDocument', UploadedFile::fake()->create('x.exe', 10))->call('saveDraft')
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
    expect($request->status)->toBe('pending')->and($employee->fresh()->profileStatus())->toBe('Change awaiting approval');

    test()->actingAs(hrUser($company));
    Livewire::test(ProfileChangeReview::class)->set('comment.'.$request->id, 'Checked')->call('decide', $request->id, 'approved')->assertHasErrors('selected.'.$request->id);
    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['present_city']])->set('comment.'.$request->id, 'Checked')->call('decide', $request->id, 'approved');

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
    test()->actingAs(hrUser($company));

    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['present_city']])->set('comment.'.$request->id, 'Please redo.')->call('decide', $request->id, 'rejected');

    expect($employee->fresh()->profile->data['present_city'])->toBe('C')->and($request->fresh()->status)->toBe('rejected');
});

test('users without the review permission cannot open the review or checklist pages', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['profile.self']));
    test()->get('/profile-changes')->assertForbidden();
    test()->get('/onboarding')->assertForbidden();
});

test('certificates and previous-job letters can be uploaded per row and opened only by allowed users', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee])->call('setTab', 'education')->call('addEducation')
        ->set('education.0.degree', 'BBA')->set('education.0.institution', 'Dhaka College')->set('education.0.field', 'Management')
        ->set('education.0.start_year', '2015')->set('education.0.end_year', '2019')->set('education.0.location', 'Dhaka')
        ->set('education.0.grade', 'CGPA 3.6')->set('education.0.activities', 'Debate club')
        ->set('eduFile.0', UploadedFile::fake()->create('degree.pdf', 50, 'application/pdf'))
        ->assertHasNoErrors();
    expect($c->get('education')[0]['files'][0]['name'])->toBe('degree.pdf');
    $c->set('eduFile.0', UploadedFile::fake()->create('virus.exe', 5))->assertHasErrors('eduFile.0');
    $c->call('saveAndContinue')->assertHasNoErrors();

    $c->call('addEmployment')->set('employment.0.company', 'Acme')->set('employment.0.title', 'Clerk')->set('employment.0.start_date', '2020-01-01')
        ->set('empKind.0', 'Payslip')
        ->set('empFile.0', UploadedFile::fake()->create('payslip.pdf', 50, 'application/pdf'))
        ->call('saveAndContinue')->assertHasNoErrors();
    $c->set('attachmentFile.resume', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'))->call('saveDraft');

    $profile = $employee->fresh()->profile;
    expect($profile->employment[0]['files'][0]['kind'])->toBe('Payslip')
        ->and($profile->attachments['resume'][0]['name'])->toBe('cv.pdf');

    $path = $profile->education[0]['files'][0]['path'];
    test()->get(route('employees.file', ['employee' => $employee, 'path' => $path]))->assertOk();
    test()->get(route('employees.file', ['employee' => $employee, 'path' => '.env']))->assertNotFound();

    // Opening the profile is not enough: uploads need "Uploaded documents".
    test()->actingAs(makeUser($company, ['employee_profiles.view', 'field_access.employment']))->get(route('employees.show', ['employee' => $employee, 'tab' => 'employment']))
        ->assertOk()->assertSee('Acme')->assertDontSee('payslip.pdf');
    test()->get(route('employees.file', ['employee' => $employee, 'path' => $path]))->assertNotFound();
    test()->actingAs(makeUser($company, ['employee_profiles.view', 'field_access.documents']))->get(route('employees.file', ['employee' => $employee, 'path' => $path]))->assertOk();

    $other = makeUser($company, ['profile.self']);
    employeeFor($other, $company, 'EMP-002');
    test()->actingAs($other)->get(route('employees.file', ['employee' => $employee, 'path' => $path]))->assertForbidden();
});

test('after submission a new passport goes to HR and is applied on approval', function () use ($personal) {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $employee->profileRecord()->update(['data' => $personal, 'submitted_at' => now(), 'id_document_type' => 'NID', 'id_document_number' => '111', 'id_document_path' => 'x', 'id_document_name' => 'nid.pdf']);
    test()->actingAs($me);

    Livewire::test(ProfileEdit::class, ['employee' => $employee->fresh()])->call('setTab', 'documents')
        ->set('idType', 'Passport')->set('idNumber', 'a1234567')->set('reason', 'Got a passport')
        ->set('idDocument', UploadedFile::fake()->create('passport.pdf', 50, 'application/pdf'))
        ->call('saveAndContinue')->assertHasNoErrors();
    expect($employee->fresh()->profile->id_document_type)->toBe('NID');

    $request = ProfileChangeRequest::first();
    test()->actingAs(hrUser($company));
    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['id_document']])->set('comment.'.$request->id, 'Checked')->call('decide', $request->id, 'approved');

    $profile = $employee->fresh()->profile;
    expect($profile->id_document_type)->toBe('Passport')->and($profile->id_document_number)->toBe('A1234567')
        ->and($profile->id_document_name)->toBe('passport.pdf');
});

test('the profile pages show the prototype layout with locked work details and every tab', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    test()->get("/employees/{$employee->id}/edit")->assertOk()
        ->assertSeeInOrder(['Personal Information', 'Education', 'Employment History', 'Documents', 'Profile Change History', 'HR Documents'])
        ->assertSee('Managed by HR')->assertSee('Locked')->assertSee('Onboarding progress');
    Livewire::test(ProfileEdit::class, ['employee' => $employee])->call('setTab', 'documents')->assertSee('NID / Passport')->assertSee('Résumé / CV');
    Livewire::test(ProfileView::class, ['employee' => $employee])->call('setTab', 'documents')->assertSee('Proof of address');
});
test('every education field must be filled in to save the tab, but a draft may be partial', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee])->call('setTab', 'education')->call('addEducation')
        ->set('education.0.degree', 'BBA')->set('education.0.institution', 'Dhaka College');
    $c->call('saveAndContinue')->assertHasErrors([
        'education.0.field', 'education.0.start_year', 'education.0.end_year',
        'education.0.location', 'education.0.grade',
    ])->assertHasNoErrors('education.0.activities')->assertSee('The field of study field is required.');
    $c->call('saveDraft')->assertHasNoErrors();
    expect($employee->fresh()->profile->isSectionSaved('education'))->toBeFalse();
});
test('submitting a profile sends HR one review item and a notification; rejecting part removes it', function () use ($personal) {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $hr = hrUser($company);
    test()->actingAs($me);

    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee]);
    $c->set('data', $personal + array_fill_keys(array_keys(array_merge(...array_values(config('profile.sections')))), ''))->call('saveAndContinue');
    $c->set('noEducation', true)->call('saveAndContinue')->set('noEmployment', true)->call('saveAndContinue')->assertSet('tab', 'documents')->assertSee('Save and submit for review');
    $c->set('idType', 'NID')->set('idNumber', '123')
        ->set('idDocument', UploadedFile::fake()->create('id.pdf', 50, 'application/pdf'))
        ->call('saveAndSubmit')->assertHasNoErrors();

    $request = ProfileChangeRequest::firstOrFail();
    expect($request->status)->toBe('pending')
        ->and(collect($request->changes)->pluck('key'))->toContain('personal_email', 'id_document')
        ->and($hr->notifications()->count())->toBe(1);

    test()->actingAs($hr);
    $idPath = $employee->fresh()->profile->id_document_path;
    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['id_document']])
        ->call('startReject', $request->id)->set("comment.{$request->id}", 'Blurry scan')->call('decide', $request->id, 'rejected');
    $profile = $employee->fresh()->profile;
    expect($profile->id_document_path)->toBeNull()->and($profile->data['personal_email'])->toBe('li@example.org');
    Storage::disk('local')->assertMissing($idPath);
});

test('a replaced ID file is deleted once the new one is saved', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    Storage::disk('local')->put('id-documents/old.pdf', 'x');
    $employee->profileRecord()->update(['id_document_type' => 'NID', 'id_document_number' => '1', 'id_document_path' => 'id-documents/old.pdf', 'id_document_name' => 'old.pdf']);
    test()->actingAs($me);

    Livewire::test(ProfileEdit::class, ['employee' => $employee->fresh()])->call('setTab', 'documents')
        ->set('idDocument', UploadedFile::fake()->create('new.jpg', 50, 'image/jpeg'))
        ->assertSee('is ready but not saved yet')->assertSee('New file not saved')->call('saveDraft')->assertHasNoErrors()
        ->assertDontSee('New file not saved')->assertSee('new.jpg');
    expect($employee->fresh()->profile->id_document_name)->toBe('new.jpg');
    Storage::disk('local')->assertMissing('id-documents/old.pdf');
});

test('each profile section shows its own progress, so a half-filled section is not complete', function () {
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    $user = makeUser($company, ['profile.self']);
    $employee = employeeFor($user, $company);
    $profile = $employee->profileRecord();
    $profile->update(['data' => ['full_legal_name' => 'Mira Sen', 'personal_email' => 'p@x.com'], 'education' => [['institution' => 'DU', 'degree' => 'BSc']]]);

    $sections = $employee->fresh()->sectionProgress();
    expect($sections['personal']['percent'])->toBeGreaterThan(0)->toBeLessThan(100)
        ->and($sections['education']['percent'])->toBeGreaterThan(0)->toBeLessThan(100)
        ->and($sections['employment']['note'])->toBe('Not started')
        ->and($employee->fresh()->onboardingSteps()['Personal Information'])->toBeFalse();
});

it('names the real approver instead of HR on a Super Admin profile', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $super = makeUser($company, ['profile.self']);
    $super->role->forceFill(['is_system' => true])->save();
    $employee = employeeFor($super->fresh(), $company);

    expect($employee->fresh()->approverLabel())->not->toBe('HR')->not->toBeEmpty();
});
