<?php

use App\Livewire\DocumentLibrary;
use App\Livewire\EmployeeForm;
use App\Livewire\ProfileChangeReview;
use App\Livewire\ProfileEdit;
use App\Livewire\ProfileView;
use App\Models\Company;
use App\Models\EmployeeDocument;
use App\Models\HrDocument;
use App\Models\ProfileChangeRequest;
use Livewire\Livewire;

function makeTemplate(Company $company, string $title = 'NDA'): HrDocument
{
    return HrDocument::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'title' => $title, 'category' => 'Legal agreement', 'version' => '1.0',
        'source' => 'text', 'content' => 'Body text',
    ]);
}

test('my profile never 404s: it redirects for linked users and explains for others', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $linked = makeUser($company, ['profile.self']);
    $employee = employeeFor($linked, $company);
    test()->actingAs($linked)->get('/my-profile')->assertRedirect("/employees/{$employee->id}");

    test()->actingAs(makeUser($company, []))->get('/my-profile')->assertOk()->assertSee('No employee record is linked');
});

test('HR creates a template and assigns it; the employee sees it and the step reopens', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs(makeUser($company, ['documents.manage']));

    Livewire::test(DocumentLibrary::class)->set(['title' => 'NDA', 'content' => 'Body'])->call('save')->assertHasNoErrors();
    $doc = HrDocument::first();

    Livewire::test(DocumentLibrary::class)->call('startAssign', $doc->id)->call('assign')->assertHasErrors('employeeIds');
    Livewire::test(DocumentLibrary::class)->call('startAssign', $doc->id)->set('employeeIds', [$employee->id])->call('assign')->assertHasNoErrors();
    Livewire::test(DocumentLibrary::class)->call('startAssign', $doc->id)->set('employeeIds', [$employee->id])->call('assign');

    expect(EmployeeDocument::count())->toBe(1)->and($employee->onboardingSteps()['Accept HR documents'])->toBeFalse();
    expect($me->notifications()->count())->toBe(1);
});

test('a template needs text or a file and cannot be assigned across companies', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $foreign = employeeFor(null, $b);
    $doc = makeTemplate($a);
    test()->actingAs(makeUser($a, ['documents.manage']));

    Livewire::test(DocumentLibrary::class)->set(['title' => 'X', 'content' => ''])->call('save')->assertHasErrors('content');
    Livewire::test(DocumentLibrary::class)->set(['title' => 'X', 'source' => 'file'])->call('save')->assertHasErrors('file');
    Livewire::test(DocumentLibrary::class)->call('startAssign', $doc->id)->set('employeeIds', [$foreign->id])->call('assign')->assertHasErrors('employeeIds.0');
});

test('the owner accepts a document with a matching name; others cannot', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    makeTemplate($company)->assignTo($employee);
    $row = EmployeeDocument::first();

    test()->actingAs($me);
    $c = Livewire::test(ProfileView::class, ['employee' => $employee])->call('openDocument', $row->id);
    $c->call('accept')->assertHasErrors(['confirmRead', 'signature']);
    $c->set('confirmRead', true)->set('signature', 'Someone Else')->call('accept')->assertHasErrors('signature');
    $c->set('signature', 'li wei')->call('accept')->assertHasNoErrors();

    expect($row->fresh()->accepted_at)->not->toBeNull()->and($employee->fresh()->onboardingSteps()['Accept HR documents'])->toBeTrue();

    $hr = makeUser($company, ['employees.manage']);
    test()->actingAs($hr);
    Livewire::test(ProfileView::class, ['employee' => $employee])->call('openDocument', $row->id)->call('accept')->assertForbidden();
});

test('assigning documents from the add employee form', function () {
    [$company, $dept, $pos] = companyWithStructure();
    $template = makeTemplate($company);
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->set('documentIds', [$template->id])->call('save')->assertHasNoErrors();
    expect(EmployeeDocument::count())->toBe(1);
});

test('work phone sits right after work email on the add form', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['employees.manage']));

    test()->get('/employees/create')->assertSeeInOrder(['Work email', 'Work phone', 'Department']);
});

test('after submission education, employment and the ID document also need HR approval', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $employee->profileRecord()->update(['submitted_at' => now(), 'education' => [['institution' => 'Old U', 'degree' => 'BSc']], 'id_document_path' => 'x', 'id_document_name' => 'old.pdf']);
    test()->actingAs($me);

    $edu = [['institution' => 'New U', 'degree' => 'MSc', 'field' => '', 'start_year' => '', 'end_year' => '']];
    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('tab', 'education')->set('education', $edu);
    $c->call('saveAndContinue')->assertHasErrors('reason');
    $c->set('reason', 'Finished masters')->call('saveAndContinue')->assertHasNoErrors();
    expect($employee->fresh()->profile->education[0]['institution'])->toBe('Old U');

    Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('tab', 'documents')->set('reason', 'New passport')
        ->set('idDocument', Illuminate\Http\UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'))->call('saveAndContinue')->assertHasNoErrors();
    expect($employee->fresh()->profile->id_document_name)->toBe('old.pdf')->and(ProfileChangeRequest::count())->toBe(2);

    test()->actingAs(makeUser($company, ['profile-changes.review']));
    foreach (ProfileChangeRequest::all() as $request) {
        $key = $request->changes[0]['key'];
        Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => [$key]])->call('decide', $request->id, 'approved');
    }

    $profile = $employee->fresh()->profile;
    expect($profile->education[0]['institution'])->toBe('New U')->and($profile->id_document_name)->toBe('new.pdf');
});

test('a rejected ID document change deletes the pending upload', function () {
    Storage::fake('local');
    Storage::disk('local')->put('id-documents/pending.pdf', 'x');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    $employee->profileRecord()->update(['submitted_at' => now()]);
    $request = ProfileChangeRequest::create(['company_id' => $company->id, 'employee_id' => $employee->id, 'reason' => 'r',
        'changes' => [['key' => 'id_document', 'label' => 'ID', 'current' => 'None', 'requested' => 'p.pdf', 'payload' => ['path' => 'id-documents/pending.pdf', 'name' => 'p.pdf'], 'decision' => 'pending']]]);
    test()->actingAs(makeUser($company, ['profile-changes.review']));

    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['id_document']])->call('decide', $request->id, 'rejected');
    Storage::disk('local')->assertMissing('id-documents/pending.pdf');
});
