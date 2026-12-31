<?php

use App\Livewire\DocumentAssign;
use App\Livewire\DocumentTemplateBuilder;
use App\Livewire\DocumentTracking;
use App\Livewire\EmployeeDirectory;
use App\Livewire\EmployeeForm;
use App\Livewire\ProfileChangeReview;
use App\Livewire\ProfileEdit;
use App\Livewire\ProfileView;
use App\Mail\DocumentAssigned;
use App\Mail\DocumentResponse;
use App\Mail\EmployeeInvited;
use App\Models\Company;
use App\Models\DocumentVariable;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\HrDocument;
use App\Models\ProfileChangeRequest;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('variables are filled from the employee profile, aliases and custom variables mapped to a field', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    EmployeeProfile::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id,
        'data' => ['personal_phone' => '+8801712345678', 'present_street' => '12 Road', 'present_city' => 'Dhaka', 'present_country' => 'Bangladesh'],
        'education' => [], 'employment' => [], 'saved_sections' => [], 'id_document_type' => 'NID', 'id_document_number' => '1990123']);
    test()->actingAs(makeUser($company, ['documents.manage']));
    DocumentVariable::create(['key' => 'emergency_mobile', 'label' => 'Emergency mobile', 'source' => 'profile', 'profile_field' => 'personal_phone']);
    DocumentVariable::create(['key' => 'probation_period', 'label' => 'Probation period', 'source' => 'input', 'default_value' => '6 months']);

    $values = app(DocumentService::class)->defaults($employee->fresh(), ['personal_phone', 'nid_number', 'present_address', 'emergency_mobile', 'probation_period', 'bonus']);
    expect($values)->toBe([
        'personal_phone' => '+8801712345678', 'nid_number' => '1990123', 'present_address' => '12 Road, Dhaka, Bangladesh',
        'emergency_mobile' => '+8801712345678', 'probation_period' => '6 months', 'bonus' => '',
    ]);
});

test('custom variables typed by HR reach the assigned document', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    $doc = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'Offer', 'category' => 'Offer letter', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true, 'content' => '<p>Dear {{employee_name}}, probation {{probation_period}}.</p>']);
    test()->actingAs(makeUser($company, ['documents.manage']));

    Livewire::test(DocumentAssign::class)->set('templateId', $doc->id)->call('addEmployee', $employee->id)
        ->call('send')->assertHasErrors('values.probation_period')
        ->set('values.probation_period', '3 months')->call('send')->assertHasNoErrors();
    expect($employee->documents()->first()->content)->toContain('Dear Li Wei, probation 3 months.');
});

test('the builder saves new custom variables to the library and suggests defaults per document type', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['documents.manage']));

    $c = Livewire::test(DocumentTemplateBuilder::class)->set('category', 'Employment contract')->assertSee('probation_period');
    expect($c->call('createVariable', 'Bank account no.', 'input')->effects['returns'][0] ?? null)->toBe('bank_account_no');
    expect($c->call('createVariable', 'Home phone', 'profile', 'personal_phone')->effects['returns'][0] ?? null)->toBe('home_phone');
    $c->call('createVariable', 'Mapped wrong', 'profile', 'not_a_field')->assertHasErrors('newVariable');
    expect(DocumentVariable::where('key', 'home_phone')->value('profile_field'))->toBe('personal_phone');

    // Variables typed straight into the text are saved for reuse when the template is saved.
    $c->set('title', 'Contract')->set('content', '<p>{{notice_period}} and {{employee_name}}</p>')->call('saveDraft');
    expect(DocumentVariable::pluck('key')->sort()->values()->all())->toBe(['bank_account_no', 'home_phone', 'notice_period']);
    Livewire::test(DocumentTemplateBuilder::class)->assertSee('Notice Period');
});

test('the directory lists the newest employee first and can sort by when they were added', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['employees.view']));
    $old = employeeFor(null, $company, 'EMP-001');
    $old->update(['display_name' => 'Older Person', 'created_at' => now()->subDays(10)]);
    $new = employeeFor(null, $company, 'EMP-002');
    $new->update(['display_name' => 'Newest Person']);

    Livewire::test(EmployeeDirectory::class)->assertSeeInOrder(['Newest Person', 'Older Person'])
        ->set('sort', 'oldest')->assertSeeInOrder(['Older Person', 'Newest Person']);
});

test('anyone with an employee record gets their own profile menus next to what their role allows', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $hr = makeUser($company, ['employees.view', 'employees.manage', 'profile.self']);
    employeeFor($hr, $company);
    $this->actingAs($hr)->get('/employees')->assertOk()->assertSee('Edit my profile')->assertSee('Employee directory')->assertSee('Add employee')
        ->assertDontSee('Audit log');
    $noRecord = makeUser($company, ['employees.view']);
    $this->actingAs($noRecord)->get('/employees')->assertOk()->assertDontSee('Edit my profile');
});

test('the template footer is designed in the builder and printed in the Word file and the PDF', function () {
    Storage::fake('public');
    $company = Company::create(['name' => 'Acme Ltd', 'code' => 'A', 'theme_primary' => '#123456']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    Storage::disk('public')->put('logos/acme.png', $png);
    $company->update(['logo_path' => 'logos/acme.png']);
    test()->actingAs(makeUser($company, ['documents.manage']));

    Livewire::test(DocumentTemplateBuilder::class)->assertSet('footer', DocumentService::FOOTER_DEFAULT)
        ->set('title', 'NDA')->set('content', '<p>Hello {{employee_name}}</p>')
        ->set('footer.center', 'Confidential · {{employee_code}}')->set('footer.left', str_repeat('x', 201))->call('publish')->assertHasErrors('footer.left')
        ->set('footer.left', '{{company_name}}')->call('publish')->assertHasNoErrors();
    $template = HrDocument::firstOrFail();
    expect($template->footer)->toBe(['left' => '{{company_name}}', 'center' => 'Confidential · {{employee_code}}', 'right' => 'Page {{page}} of {{pages}}']);

    $employee = employeeFor(makeUser($company, ['profile.self']), $company, 'EMP-7');
    [$doc] = app(DocumentService::class)->assign($template, $employee);
    expect($doc->footer)->toBe(['left' => 'Acme Ltd', 'center' => 'Confidential · EMP-7', 'right' => 'Page {{page}} of {{pages}}']);

    $service = app(DocumentService::class);
    $zipPath = tempnam(sys_get_temp_dir(), 'dx');
    file_put_contents($zipPath, $service->docx($doc->title, (string) $doc->content, true, $employee, null, $doc->footer, '1.0'));
    $zip = new ZipArchive;
    $zip->open($zipPath);
    $footer = $zip->getFromName('word/footer1.xml');
    $header = $zip->getFromName('word/header1.xml');
    expect($footer)->toContain('Acme Ltd')->toContain('Confidential · EMP-7')->toContain('w:instr=" PAGE "')->toContain('w:instr=" NUMPAGES "')
        ->and($header)->toContain('ACME LTD')->toContain('w:color="123456"')->toContain('r:embed="rIdLogo"')
        ->and($zip->getFromName('word/media/logo.png'))->toBe($png);
    foreach (['word/document.xml', 'word/header1.xml', 'word/footer1.xml', '[Content_Types].xml'] as $part) {
        expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();
    }
    $zip->close();
    @unlink($zipPath);

    expect(substr($service->pdf($doc->title, '1.0', (string) $doc->content, $employee, null, true, $doc->footer), 0, 4))->toBe('%PDF');
});

test('details only the employee knows are not asked of HR: the document waits for their profile, then goes out filled', function () {
    Mail::fake();
    [$company, $dept, $pos] = companyWithStructure();
    $offer = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'Offer', 'category' => 'Offer letter', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true,
        'content' => '<p>{{employee_name}} earns {{salary_amount}}, lives at {{present_address}}, NID {{nid_number}}.</p>']);
    withoutApproval($company, 'onboarding');
    test()->actingAs(makeUser($company, ['employees.manage']));

    $form = Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->set('documentIds', [(string) $offer->id])
        ->call('reviewDocument', $offer->id)->assertViewHas('reviewWaiting', ['present_address', 'nid_number'])->assertSee('Filled in by Sara Khan');
    // HR only has to give the salary; the address and NID are the employee's.
    $form->call('confirmReview')->assertHasErrors('reviewValues.salary_amount')->assertHasNoErrors(['reviewValues.present_address', 'reviewValues.nid_number'])
        ->set('reviewValues.salary_amount', '50,000')->call('confirmReview')->assertHasNoErrors()
        ->call('save')->assertHasNoErrors();
    $employee = Employee::first();
    $doc = EmployeeDocument::where('employee_id', $employee->id)->sole();
    expect($doc->status)->toBe('scheduled')->and($employee->documents()->count())->toBe(0)
        ->and(session('status'))->toContain('Offer will be sent automatically once Sara submits their profile');
    Mail::assertNotSent(DocumentAssigned::class);

    // The employee leaves the NID out: the document comes back to HR as a draft instead of going out with a blank.
    EmployeeProfile::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id, 'education' => [], 'employment' => [], 'saved_sections' => [],
        'data' => ['present_street' => '1 Lake Rd', 'present_city' => 'Dhaka']]);
    // Not submitted yet: it keeps waiting.
    expect(app(DocumentService::class)->releaseWaiting($employee->fresh()))->toBe([[], []])->and($doc->fresh()->status)->toBe('scheduled');
    $employee->profile()->update(['submitted_at' => now()]);
    expect(app(DocumentService::class)->releaseWaiting($employee->fresh()))->toBe([[], ['Offer']])
        ->and($doc->fresh()->status)->toBe('draft');

    // Once everything is there it is sent, filled in with what HR typed and what the employee gave.
    $doc->refresh()->update(['status' => 'scheduled', 'values' => ['__typed' => ['salary_amount' => '50,000'], '__due_days' => 5]]);
    $employee->profile()->update(['id_document_number' => 'NID-77']);
    expect(app(DocumentService::class)->releaseWaiting($employee->fresh()))->toBe([['Offer'], []]);
    $doc->refresh();
    expect($doc->status)->toBe('sent')->and($doc->content)->toContain('Sara Khan earns 50,000, lives at 1 Lake Rd, Dhaka, NID NID-77.')
        ->and($doc->due_at->toDateString())->toBe(now()->addDays(5)->toDateString());
});

test('the assign page holds a document for an employee who has not submitted their profile, but not for one who has', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $new = employeeFor(makeUser($company, ['profile.self']), $company, 'EMP-1');
    $done = employeeFor(makeUser($company, ['profile.self']), $company, 'EMP-2');
    EmployeeProfile::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $done->id, 'education' => [], 'employment' => [], 'saved_sections' => [], 'data' => [], 'submitted_at' => now()]);
    $doc = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'NDA', 'category' => 'Legal agreement', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true, 'content' => '<p>{{employee_name}}, NID {{nid_number}}</p>']);
    test()->actingAs(makeUser($company, ['documents.manage']));

    Livewire::test(DocumentAssign::class)->set('templateId', $doc->id)->call('addEmployee', $new->id)
        ->assertSee('Employee fills in')->call('send')->assertHasNoErrors()->assertRedirect();
    expect(EmployeeDocument::where('employee_id', $new->id)->value('status'))->toBe('scheduled')
        ->and(session('status'))->toContain('submit their profile');

    // Their profile is in and the NID is still empty: HR must enter it.
    Livewire::test(DocumentAssign::class)->set('templateId', $doc->id)->call('addEmployee', $done->id)
        ->call('send')->assertHasErrors('values.nid_number');
});

test('review fixes: unsent downloads, stuck release, onboarding step, no-login drafts, notices and work-details edit', function () {
    Mail::fake();
    [$company, $dept, $pos] = companyWithStructure();
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company, 'EMP-9');
    $doc = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'NDA', 'category' => 'Legal agreement', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true, 'content' => '<p>{{employee_name}} NID {{nid_number}}</p>']);
    $service = app(DocumentService::class);

    // 1. An employee cannot download a document that was never sent to them.
    test()->actingAs(makeUser($company, ['documents.manage']));
    $held = $service->hold($doc, $employee, [], null, ['due_at' => now()->addDays(3)->toDateString()]);
    test()->actingAs($me)->get(route('employee-documents.download', $held))->assertNotFound();

    // 3. Waiting documents keep the onboarding step open.
    expect($employee->fresh()->onboardingSteps()['Accept HR documents'])->toBeFalse();

    // 7. The wording is frozen at review: editing the template later does not change it.
    $doc->update(['content' => '<p>Changed later</p>']);

    // 2. A correction request filed while the first submission is checked must not leave it stuck.
    $profile = EmployeeProfile::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id, 'education' => [], 'employment' => [],
        'saved_sections' => [], 'data' => [], 'id_document_number' => 'N-1', 'submitted_at' => now()]);
    $first = ProfileChangeRequest::create(['employee_id' => $employee->id, 'reason' => 'x', 'changes' => [['key' => 'personal_phone', 'label' => 'Phone', 'current' => '', 'requested' => '+8801711111111', 'decision' => 'pending', 'initial' => true]]]);
    $second = ProfileChangeRequest::create(['employee_id' => $employee->id, 'reason' => 'y', 'changes' => [['key' => 'personal_email', 'label' => 'Email', 'current' => '', 'requested' => 'a@b.co', 'decision' => 'pending']]]);
    $reviewer = hrUser($company);
    test()->actingAs($reviewer);
    $review = Livewire::test(ProfileChangeReview::class);
    $review->set('selected.'.$first->id, ['personal_phone'])->set('comment.'.$first->id, 'Checked')->call('decide', $first->id, 'approved');
    expect($held->fresh()->status)->toBe('scheduled');
    $review->set('selected.'.$second->id, ['personal_email'])->set('comment.'.$second->id, 'Checked')->call('decide', $second->id, 'approved');
    expect($held->fresh()->status)->toBe('sent')->and($held->fresh()->content)->toContain('Li Wei NID N-1')->not->toContain('Changed later');

    // 8. Revoking tells the employee.
    test()->actingAs(makeUser($company, ['documents.manage']));
    Livewire::test(DocumentTracking::class)->call('revoke', $held->id);
    expect($me->notifications()->get()->contains(fn ($n) => str_starts_with($n->data['title'] ?? '', 'Document withdrawn')))->toBeTrue();
    Mail::assertSent(DocumentResponse::class);

    // 11. HR corrects work details; the login email follows.
    $employee->update(['user_id' => $me->id, 'work_phone' => '+8801700000001']);
    withoutApproval($company, 'employment_change');
    test()->actingAs(makeUser($company, ['employees.manage']));
    Livewire::test(EmployeeForm::class, ['employee' => $employee->fresh()])->assertSet('editingId', $employee->id)->assertSee('Edit work details')
        ->set('firstName', 'Lee')->set('lastName', 'Wong')->set('workEmail', 'Lee.Wong@Example.com')->set('departmentId', $dept->id)->set('positionId', $pos->id)
        ->set('workCountry', 'Bangladesh')->set('officeCity', 'Dhaka')
        ->call('update')->assertHasNoErrors()->assertRedirect(route('employees.show', $employee));
    expect($employee->fresh()->display_name)->toBe('Lee Wong')->and($me->fresh()->email)->toBe('lee.wong@example.com')
        ->and(Employee::count())->toBe(1);
});

test('without a login nothing is sent: documents wait for the portal invite, then go out', function () {
    Mail::fake();
    [$company, $dept, $pos] = companyWithStructure();
    $plain = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'Handbook', 'category' => 'Policy', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true, 'content' => '<p>{{employee_name}} read the handbook.</p>']);
    $nda = HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'NDA', 'category' => 'Legal agreement', 'version' => '1.0',
        'status' => 'active', 'source' => 'text', 'is_html' => true, 'content' => '<p>{{employee_name}} NID {{nid_number}}</p>']);
    withoutApproval($company, 'onboarding');
    test()->actingAs(makeUser($company, ['employees.manage', 'documents.manage']));

    Livewire::test(EmployeeForm::class)->set(validEmployee($dept, $pos))->set('createLogin', false)->set('documentIds', [(string) $plain->id, (string) $nda->id])
        ->call('reviewDocument', $plain->id)->assertSee('No login will be created')->call('confirmReview')
        ->call('reviewDocument', $nda->id)->call('confirmReview')
        ->assertSee('Reviewed · on hold until invited')->call('save')->assertHasNoErrors();
    $employee = Employee::sole();
    expect($employee->user_id)->toBeNull()
        ->and(EmployeeDocument::pluck('status')->unique()->all())->toBe(['scheduled'])
        ->and(EmployeeDocument::first()->stateLabel())->toBe('Waiting for login')
        ->and(session('status'))->toContain('on hold because Sara has no login yet');
    Mail::assertNotSent(DocumentAssigned::class);

    // The profile shows why, and HR invites them: the handbook goes out, the NDA waits for their profile.
    Livewire::test(ProfileView::class, ['employee' => $employee])->assertSee('No portal login yet')->assertSee('Invite to portal')
        ->call('invite')->assertRedirect(route('employees.show', $employee));
    expect($employee->fresh()->user_id)->not->toBeNull()
        ->and(EmployeeDocument::where('title', 'Handbook')->value('status'))->toBe('sent')
        ->and(EmployeeDocument::where('title', 'NDA')->first()->stateLabel())->toBe('Waiting for profile');
    Mail::assertSent(EmployeeInvited::class);
});
test('an employee sees only the menus their role allows; the address copy button fills the permanent address', function () {
    [$company] = companyWithStructure();
    $me = makeUser($company, ['profile.update', 'directory.view']);
    $employee = employeeFor($me, $company, 'EMP-5');

    $html = test()->actingAs($me)->get(route('dashboard'))->assertOk()->getContent();
    foreach (['Employee directory', 'Edit my profile', 'My HR documents'] as $label) {
        expect($html)->toContain($label);
    }
    foreach (['Add employee', 'HR Document Library', 'Departments &amp; positions', 'Audit log', 'aria-disabled="true"'] as $label) {
        expect($html)->not->toContain($label);
    }

    expect(config('profile.sections.Personal Information') ?? array_merge(...array_values(config('profile.sections'))))->not->toHaveKey('local_name');

    Livewire::test(ProfileEdit::class, ['employee' => $employee])
        ->set('data.present_street', '1 Lake Rd')->set('data.present_city', 'Dhaka')->set('data.present_country', 'Bangladesh')->set('data.perm_street', 'old')
        ->call('copyPresentAddress')->assertSet('data.perm_street', '1 Lake Rd')->assertSet('data.perm_city', 'Dhaka')->assertSet('data.perm_country', 'Bangladesh');
});
