<?php

use App\Livewire\DocumentAssign;
use App\Livewire\DocumentReview;
use App\Livewire\DocumentTemplateBuilder;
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

    Livewire::test(DocumentTemplateBuilder::class)->set(['title' => 'NDA', 'category' => 'Legal agreement', 'content' => '<p>Body</p>'])->call('publish')->assertHasNoErrors();
    $doc = HrDocument::first();
    expect($doc->status)->toBe('active')->and($doc->is_html)->toBeTrue();

    Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->set('employeeIds', [])->call('send')->assertHasErrors('employeeIds');
    Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->call('addEmployee', $employee->id)->call('send')->assertHasNoErrors();
    Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->call('addEmployee', $employee->id)->call('send');

    expect(EmployeeDocument::count())->toBe(1)->and($employee->onboardingSteps()['Accept HR documents'])->toBeFalse();
    expect($me->notifications()->count())->toBe(1);
});

test('a template needs text or a file and cannot be assigned across companies', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $foreign = employeeFor(null, $b);
    $doc = makeTemplate($a);
    test()->actingAs(makeUser($a, ['documents.manage']));

    Livewire::test(DocumentTemplateBuilder::class)->set(['title' => 'X', 'category' => 'Other', 'content' => '<p><br></p>'])->call('publish')->assertHasErrors('content');
    Livewire::test(DocumentTemplateBuilder::class)->set(['title' => 'X', 'category' => 'Other', 'source' => 'file'])->call('publish')->assertHasErrors('file');
    Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->set('employeeIds', [$foreign->id])->call('send')->assertHasErrors('employeeIds.0');
});

test('the owner accepts a document with a matching name; others cannot', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    makeTemplate($company)->assignTo($employee);
    $row = EmployeeDocument::first();

    test()->actingAs($me);
    $c = Livewire::test(DocumentReview::class, ['employeeDocument' => $row]);
    expect($row->fresh()->viewed_at)->not->toBeNull(); // opening it clears the NEW badge
    $c->set('signatureName', '')->call('accept')->assertHasErrors(['confirm', 'signatureName']);
    $c->set('confirm', true)->set('signatureName', 'Someone Else')->call('accept')->assertHasErrors('signatureName');
    $c->set('signatureName', 'li wei')->call('accept')->assertHasNoErrors()->assertRedirect();

    $row->refresh();
    expect($row->accepted_at)->not->toBeNull()->and($row->signature_method)->toBe('typed')
        ->and($employee->fresh()->onboardingSteps()['Accept HR documents'])->toBeTrue();

    $hr = makeUser($company, ['employees.manage']);
    test()->actingAs($hr);
    Livewire::test(DocumentReview::class, ['employeeDocument' => $row])->call('accept')->assertForbidden();
    test()->actingAs(makeUser($company, []))->get("/my-documents/{$row->id}")->assertForbidden();
});

test('assigning documents from the add employee form', function () {
    [$company, $dept, $pos] = companyWithStructure();
    $template = makeTemplate($company);
    test()->actingAs(makeUser($company, ['employees.manage']));

    $form = Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->set('documentIds', [$template->id]);
    $form->call('save')->assertHasErrors('documentIds');
    expect(EmployeeDocument::count())->toBe(0);
    $form->call('confirmReview')->call('save')->assertHasNoErrors();
    expect(EmployeeDocument::count())->toBe(1)->and(EmployeeDocument::first()->status)->toBe('sent');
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

    $edu = [['institution' => 'New U', 'degree' => 'MSc', 'field' => 'Physics', 'start_year' => '2020', 'end_year' => '2022', 'location' => 'Dhaka', 'grade' => 'A', 'activities' => 'Thesis']];
    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('tab', 'education')->set('education', $edu);
    $c->call('saveAndContinue')->assertHasErrors('reason');
    $c->set('reason', 'Finished masters')->call('saveAndContinue')->assertHasNoErrors();
    expect($employee->fresh()->profile->education[0]['institution'])->toBe('Old U');

    Livewire::test(ProfileEdit::class, ['employee' => $employee])->set('tab', 'documents')->set('reason', 'New passport')->set('idType', 'Passport')->set('idNumber', 'A123')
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

    Livewire::test(ProfileChangeReview::class)->set('selected', [$request->id => ['id_document']])->set('comment.'.$request->id, 'Please redo.')->call('decide', $request->id, 'rejected');
    Storage::disk('local')->assertMissing('id-documents/pending.pdf');
});

test('a draft template cannot be assigned until it is published', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(null, $company);
    test()->actingAs(makeUser($company, ['documents.manage']));

    // A draft may be saved half-finished.
    Livewire::test(DocumentTemplateBuilder::class)->set(['title' => 'Offer', 'category' => 'Offer letter', 'content' => ''])->call('saveDraft')->assertHasNoErrors();
    $doc = HrDocument::first();
    expect($doc->status)->toBe('draft');

    Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->assertSet('templateId', null);
});

test('assigning captures missing variables, drafts send nothing, and tracking reminds, extends and revokes', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs(makeUser($company, ['documents.manage']));
    $doc = HrDocument::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'title' => 'Offer', 'category' => 'Offer letter', 'version' => '1.0', 'source' => 'text', 'is_html' => true,
        'content' => '<p>Dear {{employee_name}}, salary {{salary_amount}} from {{start_date}}.</p><script>alert(1)</script>',
    ]);

    $c = Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->call('addEmployee', $employee->id);
    expect($c->get('values'))->toHaveKeys(['employee_name', 'salary_amount', 'start_date']);
    $c->set('values.salary_amount', '')->call('send')->assertHasErrors('values.salary_amount');

    // Save draft: stored, but the employee is not told.
    $c->set('values.salary_amount', '$5,000 / month')->call('saveDraft')->assertHasNoErrors();
    $row = EmployeeDocument::first();
    expect($row->status)->toBe('draft')->and($me->notifications()->count())->toBe(0)->and($employee->documents()->count())->toBe(0);

    // Continue the draft and send it.
    Livewire::withQueryParams(['draft' => $row->id])->test(DocumentAssign::class)
        ->assertSet('values.salary_amount', '$5,000 / month')->call('send')->assertHasNoErrors();
    $row->refresh();
    expect($row->status)->toBe('sent')->and($row->content)->toContain('$5,000 / month')->not->toContain('<script')
        ->and($me->notifications()->count())->toBe(1)->and(EmployeeDocument::count())->toBe(1);

    $t = Livewire::test(\App\Livewire\DocumentTracking::class)->assertSee('Offer');
    $t->call('remind', $row->id);
    expect($row->fresh()->reminded_at)->not->toBeNull()->and($me->notifications()->count())->toBe(2);

    $row->update(['due_at' => now()->subDay()]);
    expect($row->fresh()->state())->toBe('overdue');
    $t->call('extend', $row->id);
    expect($row->fresh()->state())->toBe('pending');

    $t->call('revoke', $row->id);
    expect($row->fresh()->status)->toBe('revoked')->and($employee->documents()->count())->toBe(0);
});

test('templates export to a Word file', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['documents.manage']));
    $doc = makeTemplate($company);

    Livewire::test(\App\Livewire\DocumentLibrary::class)->call('download', $doc->id, 'docx')->assertFileDownloaded('nda.docx');
    $bytes = app(\App\Services\DocumentService::class)->docx('NDA', '<p><b>Hello</b></p><ul><li>One</li></ul><table><tr><td>A</td></tr></table>', true);
    expect(substr($bytes, 0, 2))->toBe('PK');
});

test('the document library screens load', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['documents.manage']));
    $doc = makeTemplate($company);

    foreach (['/documents', '/documents/templates/create', "/documents/templates/{$doc->id}/edit", '/documents/assign', '/documents/tracking'] as $url) {
        test()->get($url)->assertOk();
    }
    test()->actingAs(makeUser($company, []))->get('/documents/tracking')->assertForbidden();
});

test('an employee can sign with an uploaded signature, ask for clarification, and HR is told', function () {
    Storage::fake('local');
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $hr = makeUser($company, ['documents.manage']);
    test()->actingAs($hr);
    [$row] = app(\App\Services\DocumentService::class)->assign(makeTemplate($company), $employee, null, null, ['due_at' => now()->addWeek()->toDateString()]);

    test()->actingAs($me);
    Livewire::test(DocumentReview::class, ['employeeDocument' => $row])->call('decline')->assertHasErrors('comment');
    Livewire::test(DocumentReview::class, ['employeeDocument' => $row])->set('comment', 'Is the start date right?')->call('decline')->assertHasNoErrors();
    expect($row->fresh()->state())->toBe('declined')->and($hr->unreadNotifications()->count())->toBe(1);

    // A clarification waits on HR: no reminders, only a reply reopens it.
    test()->actingAs($hr);
    test()->get("/documents/assignments/{$row->id}/respond")->assertOk()->assertSee('Is the start date right?');
    Livewire::test(\App\Livewire\DocumentTracking::class)->call('bulkRemind');
    expect($row->fresh()->reminded_at)->toBeNull();
    Livewire::test(\App\Livewire\DocumentRespond::class, ['employeeDocument' => $row->fresh()])->call('submit')->assertHasErrors('note');
    Livewire::test(\App\Livewire\DocumentRespond::class, ['employeeDocument' => $row->fresh()])->set('note', 'Yes, 1 January.')->call('submit')->assertHasNoErrors();
    \App\Support\NotificationSync::reconcile($hr);
    expect($row->fresh()->state())->toBe('pending')->and($hr->unreadNotifications()->count())->toBe(0)
        ->and($row->messages()->pluck('kind')->all())->toBe(['clarification', 'reply']);
    Mail::assertSent(\App\Mail\DocumentResponse::class);

    test()->actingAs($me);
    Livewire::test(DocumentReview::class, ['employeeDocument' => $row])->set('method', 'upload')->set('confirm', true)
        ->set('signatureImage', Illuminate\Http\UploadedFile::fake()->image('sig.png', 300, 100))->call('accept')->assertHasNoErrors();
    $row->refresh();
    expect($row->signature_method)->toBe('upload')->and($row->signature_path)->not->toBeNull();
    test()->get("/employee-documents/{$row->id}/download")->assertOk();
});

test('acknowledgment letters need no signature and the HR Documents tab filters by stage', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs(makeUser($company, ['documents.manage']));
    $letter = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'Promotion Letter', 'category' => 'Promotion letter',
        'version' => '1.0', 'source' => 'text', 'content' => 'Congratulations {{employee_name}}, effective {{effective_date}}.']);
    $service = app(\App\Services\DocumentService::class);
    [$promo] = $service->assign($letter, $employee, ['effective_date' => '2027-01-01'], null, ['requires_signature' => false]);
    $service->assign(makeTemplate($company), $employee);

    test()->actingAs($me);
    $tab = Livewire::test(ProfileView::class, ['employee' => $employee, 'tab' => 'hrdocs'])
        ->assertSee('Career &amp; Promotions', false)->assertSee('Review &amp; Accept', false)->assertSee('Effective 1 January 2027');
    $tab->set('docFilter', 'career')->assertSee('Promotion Letter')->assertDontSee('NDA');

    Livewire::test(DocumentReview::class, ['employeeDocument' => $promo])->set('confirm', true)->call('accept')->assertHasNoErrors();
    expect($promo->fresh()->signature_method)->toBe('acknowledged')->and($promo->fresh()->employeeLabel())->toBe('Acknowledged');
});

test('notifications open the item they are about', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    makeTemplate($company)->assignTo($employee);
    $row = EmployeeDocument::first();
    $notification = $me->notifications()->first();

    test()->actingAs($me)->get("/notifications/{$notification->id}/open")->assertRedirect("/my-documents/{$row->id}?from=notifications");
    expect($notification->fresh()->read_at)->toBeNull(); // still needs signing
    test()->get('/notifications')->assertSee('Review')->assertDontSee('Mark as read');
});
test('HR can revise or withdraw a declined document', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $hr = makeUser($company, ['documents.manage']);
    test()->actingAs($hr);
    [$row] = app(\App\Services\DocumentService::class)->assign(makeTemplate($company), $employee);
    $version = $row->version;

    test()->actingAs($me);
    Livewire::test(DocumentReview::class, ['employeeDocument' => $row])->set('comment', 'Clause 2 is wrong.')->call('decline', 'decline')->assertHasNoErrors();
    expect($row->fresh()->response_type)->toBe('decline')->and($row->fresh()->stateLabel())->toBe('Declined - Awaiting HR');

    test()->actingAs($hr);
    Livewire::test(\App\Livewire\DocumentRespond::class, ['employeeDocument' => $row->fresh()])
        ->set('action', 'revised')->set('wording', '<p>Clause 2, corrected.</p>')->call('submit')->assertHasNoErrors();
    $row->refresh();
    expect($row->state())->toBe('pending')->and($row->content)->toContain('corrected')->and($row->version)->not->toBe($version);

    test()->actingAs($me);
    Livewire::test(DocumentReview::class, ['employeeDocument' => $row])->set('comment', 'Still not right.')->call('decline', 'decline');
    test()->actingAs($hr);
    Livewire::test(\App\Livewire\DocumentRespond::class, ['employeeDocument' => $row->fresh()])->set('action', 'withdrawn')->set('note', 'We will issue a new one.')->call('submit')->assertHasNoErrors();
    expect($row->fresh()->state())->toBe('revoked')->and($row->messages()->count())->toBe(4);
    test()->get("/documents/assignments/{$row->id}/respond")->assertNotFound();
});
test('tracking shows a clarification, then that HR replied, with the conversation on demand', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $hr = makeUser($company, ['documents.manage']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($hr);
    [$doc] = app(App\Services\DocumentService::class)->assign(makeTemplate($company), $employee);

    test()->actingAs($me);
    Livewire::test(App\Livewire\DocumentReview::class, ['employeeDocument' => $doc->fresh()])
        ->set('comment', 'What does clause 3 mean?')->call('decline', 'clarification');

    test()->actingAs($hr);
    $t = Livewire::test(App\Livewire\DocumentTracking::class)->set('grouped', false);
    $t->assertSee('Clarification Requested')->assertSee('Show conversation (1)')->assertDontSee('Asked for clarification');
    $t->call('toggleThread', $doc->id)->assertSee('Asked for clarification')->assertSee('Conversation with the employee');

    Livewire::test(App\Livewire\DocumentRespond::class, ['employeeDocument' => $doc->fresh()])
        ->set('action', 'reply')->set('note', 'It covers confidentiality.')->call('submit');

    $t = Livewire::test(App\Livewire\DocumentTracking::class)->set('grouped', false);
    $t->assertSee('Pending Signature')->assertSee('HR replied')->assertSee('Show conversation (2)');
    $t->call('toggleThread', $doc->id)->assertSee('It covers confidentiality.');
    Livewire::test(App\Livewire\DocumentTracking::class)->call('setTab', 'replied')->assertSee($employee->display_name)->assertSee('1 HR Replied');
    Livewire::test(App\Livewire\DocumentTracking::class)->call('setTab', 'responses')->assertDontSee($employee->display_name);
});
test('HR can move an unsigned assignment to draft or revoke it, and both show under Drafts / Revoked', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $hr = makeUser($company, ['documents.manage']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $service = app(App\Services\DocumentService::class);
    [$toDraft] = $service->assign(makeTemplate($company, 'NDA'), $employee);
    [$toRevoke] = $service->assign(makeTemplate($company, 'Handbook'), $employee);
    test()->actingAs($hr);

    Livewire::test(App\Livewire\DocumentTracking::class)->call('moveToDraft', $toDraft->id);
    Livewire::test(App\Livewire\DocumentTracking::class)->call('revoke', $toRevoke->id);

    expect($toDraft->fresh()->status)->toBe('draft')->and($toRevoke->fresh()->status)->toBe('revoked');
    expect($employee->documents()->count())->toBe(0);

    Livewire::test(App\Livewire\DocumentTracking::class)->set('grouped', false)->call('setTab', 'drafts')
        ->assertSee('NDA')->assertSee('Handbook')->assertSee('Draft')->assertSee('Revoked');
});

test('a signed document cannot be moved to draft or revoked', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $hr = makeUser($company, ['documents.manage']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    [$doc] = app(App\Services\DocumentService::class)->assign(makeTemplate($company), $employee);
    $doc->update(['accepted_at' => now()]);
    test()->actingAs($hr);

    Livewire::test(App\Livewire\DocumentTracking::class)->call('moveToDraft', $doc->id)->assertNotFound();
});

test('library assign modal assigns several templates to one employee', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    $nda = makeTemplate($company, 'NDA');
    $policy = makeTemplate($company, 'Policy');
    $needsSalary = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'Offer', 'category' => 'Offer letter', 'version' => '1.0', 'source' => 'text', 'content' => 'Pay {{offered_salary}}']);
    test()->actingAs(makeUser($company, ['documents.manage']));

    $c = Livewire::test(\App\Livewire\DocumentLibrary::class)->call('openAssign', $nda->id)->assertSet('assignIds', [(string) $nda->id]);
    $c->set('assignIds', [(string) $nda->id, (string) $policy->id])->set('assignEmployeeId', $employee->id)->call('assignDocuments')->assertHasNoErrors()->assertRedirect(route('documents.tracking'));
    expect(EmployeeDocument::where('employee_id', $employee->id)->pluck('title')->sort()->values()->all())->toBe(['NDA', 'Policy'])
        ->and(EmployeeDocument::first()->due_at->toDateString())->toBe(now()->addDays(7)->toDateString());

    // A template with a value only HR can type is not refused: it becomes a draft and opens for review.
    $c->set('assignIds', [(string) $needsSalary->id])->call('assignDocuments')->assertHasNoErrors();
    $draft = EmployeeDocument::where('title', 'Offer')->firstOrFail();
    expect($draft->status)->toBe('draft');
    $c->assertRedirect(route('documents.assign', ['draft' => $draft->id, 'step' => 1, 'of' => 1]));
});

test('create new version copies a template as a draft with the next version', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $doc = makeTemplate($company, 'NDA');
    $doc->update(['version' => '1.3']);
    test()->actingAs(makeUser($company, ['documents.manage']));

    Livewire::test(\App\Livewire\DocumentLibrary::class)->call('createVersion', $doc->id);
    $copy = HrDocument::where('id', '!=', $doc->id)->first();
    expect($copy->version)->toBe('1.4')->and($copy->status)->toBe('draft')->and($doc->fresh()->version)->toBe('1.3');
    expect(\App\Livewire\DocumentLibrary::nextVersion('2'))->toBe('3')->and(\App\Livewire\DocumentLibrary::nextVersion('v1.0'))->toBe('v1.1');
});

test('merge word template fills placeholders by hand or from excel and assigns the files', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $first = employeeFor(makeUser($company, ['profile.self']), $company);
    $second = employeeFor(makeUser($company, ['profile.self']), $company, 'EMP-002');
    test()->actingAs(makeUser($company, ['documents.manage']));

    $docx = \App\Support\DocxWriter::make('A | OFFER', 'Offer', '<p>Dear {{employee_name}},</p><p>Salary: {{ offered_salary }}</p>');
    $word = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('offer-letter.docx', $docx);

    $c = Livewire::test(\App\Livewire\DocumentMerge::class)->call('show')->set('wordFile', $word())
        ->assertSet('keys', ['employee_name', 'offered_salary'])->assertSet('title', 'Offer Letter');
    $c->set('employeeId', $first->id)->assertSet('values.employee_name', $first->display_name)
        ->call('assignGenerated')->assertHasErrors('values.offered_salary');
    $c->set('values.offered_salary', '30000')->call('generatePreview')->assertSee('Salary: 30000')
        ->set('category', 'Offer letter')->call('assignGenerated')->assertHasNoErrors();

    $assignment = EmployeeDocument::where('employee_id', $first->id)->firstOrFail();
    $zip = new ZipArchive;
    $tmp = tempnam(sys_get_temp_dir(), 't');
    file_put_contents($tmp, \Illuminate\Support\Facades\Storage::disk('local')->get($assignment->file_path));
    $zip->open($tmp);
    $xml = $zip->getFromName('word/document.xml');
    $zip->close();
    expect($xml)->toContain('Dear '.$first->display_name)->toContain('Salary: 30000')->not->toContain('{{')
        ->and($assignment->source)->toBe('file')->and($assignment->values['offered_salary'])->toBe('30000');

    $xlsx = \App\Support\SimpleXlsx::write([['employee_code', 'offered_salary'], [$second->employee_code, '45000']]);
    Livewire::test(\App\Livewire\DocumentMerge::class)->call('show')->set('wordFile', $word())->set('mode', 'excel')
        ->set('excelFile', \Illuminate\Http\UploadedFile::fake()->createWithContent('data.xlsx', $xlsx))->assertHasNoErrors()
        ->call('generatePreview')->assertSee('Salary: 45000')->set('category', 'Offer letter')->call('assignGenerated')->assertHasNoErrors();
    expect(EmployeeDocument::where('employee_id', $second->id)->first()->values['offered_salary'])->toBe('45000');

    $bad = \App\Support\SimpleXlsx::write([['employee_code', 'offered_salary'], ['NOPE-1', '1']]);
    Livewire::test(\App\Livewire\DocumentMerge::class)->call('show')->set('wordFile', $word())->set('mode', 'excel')
        ->set('excelFile', \Illuminate\Http\UploadedFile::fake()->createWithContent('data.xlsx', $bad))->assertHasErrors('excelFile');
});

test('current breadcrumb is shown in dark text', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['documents.manage']))->get(route('documents'))
        ->assertSee('<span  class="font-semibold text-slate-900" aria-current="page" >HR Document Library</span>', false);
});
