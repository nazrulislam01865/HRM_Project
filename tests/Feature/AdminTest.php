<?php

use App\Livewire\AuditLogView;
use App\Livewire\DocumentAssign;
use App\Livewire\EmployeeForm;
use App\Livewire\Imports;
use App\Livewire\Login;
use App\Livewire\ProfileEdit;
use App\Livewire\Reports;
use App\Livewire\UserManager;
use App\Mail\DocumentAssigned;
use App\Mail\EmployeeInvited;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\HrDocument;
use App\Models\ImportBatch;
use App\Models\Position;
use App\Models\Role;
use App\Models\SentEmail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('profile photo accepts a valid image and rejects wrong size or type', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    test()->actingAs($me);

    Livewire::test(ProfileEdit::class, ['employee' => $employee])
        ->set('photo', UploadedFile::fake()->image('tiny.png', 50, 50))->call('savePhoto')->assertHasErrors('photo');
    Livewire::test(ProfileEdit::class, ['employee' => $employee])
        ->set('photo', UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'))->call('savePhoto')->assertHasErrors('photo');
    Livewire::test(ProfileEdit::class, ['employee' => $employee])
        ->set('photo', UploadedFile::fake()->image('me.jpg', 400, 400))->call('savePhoto')->assertHasNoErrors();

    expect($employee->fresh()->photo_path)->not->toBeNull();
    test()->get("/employees/{$employee->id}/photo")->assertOk();
    expect(ProfileEdit::PHOTO_HINT)->toContain('2 MB')->toContain('400 × 400');
});

test('assigning a document fills placeholders, applies HR edits, emails a PDF and notifies', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $doc = HrDocument::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'title' => 'Offer', 'category' => 'Offer letter', 'version' => '1.0',
        'source' => 'text', 'content' => 'Dear {{employee_name}}, salary {{ salary }} for {{position}}.',
    ]);
    test()->actingAs(makeUser($company, ['documents.manage']));

    $c = Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->call('addEmployee', $employee->id);
    expect($c->get('values'))->toHaveKeys(['employee_name', 'salary', 'position'])->and($c->get('values')['employee_name'])->toBe($employee->display_name);
    $c->set('values.salary', 'USD 5,000')->set('values.position', 'Engineer')->call('send')->assertHasNoErrors();

    $assignment = EmployeeDocument::first();
    expect($assignment->content)->toContain($employee->display_name)->toContain('USD 5,000')->not->toContain('{{');
    Mail::assertSent(DocumentAssigned::class, fn ($m) => $m->hasTo($employee->work_email));
    expect($me->notifications()->count())->toBe(1);
    test()->get("/employee-documents/{$assignment->id}/download")->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('adding an employee can create a login and email the credentials', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $structure = adminStructure($company);
    test()->actingAs(makeUser($company, ['employees.manage']));

    Livewire::test(EmployeeForm::class)->set([
        'firstName' => 'New', 'lastName' => 'Hire', 'workPhone' => '+8801711111111', 'workEmail' => 'new.hire@example.com', 'departmentId' => $structure['department']->id,
        'positionId' => $structure['position']->id, 'joinDate' => now()->addDay()->toDateString(), 'workCountry' => Employee::COUNTRIES[0],
        'officeCity' => 'Dhaka', 'createLogin' => true,
    ])->call('save')->assertHasNoErrors();

    $user = User::where('email', 'new.hire@example.com')->first();
    expect($user)->not->toBeNull()->and($user->company_id)->toBe($company->id);
    Mail::assertSent(EmployeeInvited::class, fn ($m) => $m->hasTo('new.hire@example.com') && strlen($m->temporaryPassword) >= 12);
});

test('import previews errors and only imports valid rows', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $s = adminStructure($company);
    test()->actingAs(makeUser($company, ['imports.manage']));

    $csv = "name,work_email,department,position,join_date,work_country,office_city,employment_type\n"
        .'Good One,good@example.com,'.$s['department']->name.','.$s['position']->name.',2026-01-05,'.Employee::COUNTRIES[0].',Dhaka,'.Employee::EMPLOYMENT_TYPES[0]."\n"
        .'Bad One,not-an-email,Nowhere,Nothing,05/01/2026,Atlantis,,Weird'."\n";
    $file = UploadedFile::fake()->createWithContent('people.csv', $csv);

    $c = Livewire::test(Imports::class)->set('file', $file)->call('readFile')->assertHasNoErrors();
    $batch = ImportBatch::first();
    expect($batch->valid_rows)->toBe(1)->and($batch->error_rows)->toBe(1);
    expect(Employee::where('work_email', 'good@example.com')->exists())->toBeFalse(); // nothing saved yet

    $c->call('confirm', $batch->id);
    expect(Employee::where('work_email', 'good@example.com')->exists())->toBeTrue()
        ->and(Employee::where('work_email', 'not-an-email')->exists())->toBeFalse()
        ->and($batch->fresh()->status)->toBe('completed');
});

test('a deactivated user cannot sign in and admin pages are permission gated', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $admin = makeUser($company, ['users.manage', 'audit.view', 'reports.view']);
    $other = makeUser($company, []);
    $other->role->update(['rank' => 10]); // ranked below the admin, so the admin may manage them
    test()->actingAs($admin);

    Livewire::test(UserManager::class)->call('toggleActive', $other->id);
    expect($other->fresh()->is_active)->toBeFalse();
    Livewire::test(UserManager::class)->call('toggleActive', $admin->id); // cannot deactivate yourself
    expect($admin->fresh()->is_active)->toBeTrue();

    auth()->logout();
    Livewire::test(Login::class)->set(['email' => $other->email, 'password' => 'password'])->call('login')->assertHasErrors('email');

    test()->actingAs($other)->get('/audit-log')->assertForbidden();
    test()->get('/reports')->assertForbidden();
    test()->get('/users')->assertForbidden();
});

test('audit log records actions, is company scoped and exports; reports export CSV', function () {
    $a = Company::create(['name' => 'A', 'code' => 'A']);
    $b = Company::create(['name' => 'B', 'code' => 'B']);
    $admin = makeUser($a, ['users.manage', 'audit.view', 'audit.export', 'reports.view', 'reports.export']);
    $target = makeUser($a, []);
    $target->role->update(['rank' => 10]);
    $foreignAdmin = makeUser($b, ['users.manage']);
    test()->actingAs($foreignAdmin);
    AuditLog::record('Secret B event', 'X', 'b');

    test()->actingAs($admin);
    employeeFor(null, $a);
    Livewire::test(UserManager::class)->call('toggleActive', $target->id);

    $c = Livewire::test(AuditLogView::class)->assertSee('User deactivated')->assertDontSee('Secret B event');
    $c->call('export')->assertFileDownloaded();

    Livewire::test(Reports::class)->assertSee('Headcount')->call('export')->assertFileDownloaded();
});

function adminStructure(Company $company): array
{
    $dept = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Ops']);
    $pos = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'Analyst']);

    return ['department' => $dept, 'position' => $pos];
}

test('HR can rewrite the document text for one assignment without changing the template', function () {
    Mail::fake();
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $employee = employeeFor(makeUser($company, ['profile.self']), $company);
    $doc = HrDocument::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'title' => 'Handbook', 'category' => 'Other', 'version' => '1.0', 'source' => 'text', 'content' => 'Original text.',
    ]);
    test()->actingAs(makeUser($company, ['documents.manage']));

    $c = Livewire::withQueryParams(['template' => $doc->id])->test(DocumentAssign::class)->call('addEmployee', $employee->id)->call('customizeWording');
    expect($c->get('wording'))->toBe('Original text.');
    $c->set('wording', '<p>Hello {{employee_name}}, custom wording {{bonus}}.</p>');
    expect($c->get('values'))->toHaveKeys(['employee_name', 'bonus']);
    $c->set('values.bonus', '10%')->call('send')->assertHasNoErrors();

    expect(EmployeeDocument::first()->content)->toBe("<p>Hello {$employee->display_name}, custom wording 10%.</p>")
        ->and($doc->fresh()->content)->toBe('Original text.');
});

test('an employee sees only their own workspace, a dashboard with tasks and documents, and no HR numbers', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $doc = HrDocument::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'title' => 'Code of Conduct', 'category' => 'Other', 'version' => '2.0', 'source' => 'text', 'content' => 'x',
    ]);
    $doc->assignTo($employee);

    test()->actingAs($me)->get('/')->assertOk()
        ->assertSee('My tasks')->assertSee('Documents waiting for you')->assertSee('Code of Conduct')
        ->assertDontSee('Employees</p>', false)->assertDontSee('Reporting &amp; Admin', false)->assertDontSee('aria-disabled="true"', false)
        ->assertSee("/employees/{$employee->id}?tab=hrdocs", false);
    test()->get('/employees')->assertForbidden();
    test()->get("/employees/{$employee->id}?tab=hrdocs")->assertOk()->assertSee('Code of Conduct');
});

test('every outgoing email is recorded on the Sent emails screen', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $admin = makeUser($company, ['sent_emails.view', 'documents.manage']);
    $employee = employeeFor(null, $company);
    $doc = HrDocument::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'title' => 'Policy', 'category' => 'Other', 'version' => '1.0', 'source' => 'text', 'content' => 'Hi',
    ]);
    config(['mail.default' => 'array']);
    test()->actingAs($admin);

    $doc->assignTo($employee);

    expect(SentEmail::count())->toBe(1);
    test()->get('/sent-emails')->assertOk()->assertSee($employee->work_email)->assertSee('Please review and sign: Policy');
});

test('production setup command creates a company, roles and an admin who has every permission, and refuses to run twice', function () {
    test()->artisan('hrm:setup', ['--name' => 'Acme Ltd', '--admin-name' => 'Hana Admin', '--admin-email' => 'hana@acme.test'])
        ->expectsQuestion('Admin password (at least 12 characters)', 'a-long-password-1')
        ->expectsQuestion('Repeat the password', 'a-long-password-1')
        ->assertSuccessful();

    $user = User::where('email', 'hana@acme.test')->first();
    expect($user->role->name)->toBe('Super Admin')->and($user->isSuperAdmin())->toBeTrue()
        ->and($user->can('audit.view'))->toBeTrue()->and($user->can('roles.update'))->toBeTrue()->and($user->can('sent_emails.view'))->toBeTrue();
    expect(Role::withoutGlobalScopes()->where('slug', 'admin')->value('rank'))->toBe(50)
        ->and(Role::withoutGlobalScopes()->where('slug', 'employee')->value('permissions'))->toBe(['profile.update', 'directory.view', 'my_leave.view', 'my_leave.create', 'my_attendance.view', 'my_attendance.create']);

    test()->artisan('hrm:setup', ['--name' => 'Other', '--admin-name' => 'X', '--admin-email' => 'x@y.test'])->assertFailed();
});
