<?php

use App\Livewire\AccessPreview;
use App\Livewire\ApprovalMonitoring;
use App\Livewire\ApprovalRules;
use App\Livewire\DocumentTemplateBuilder;
use App\Livewire\Leave;
use App\Livewire\MyApprovals;
use App\Livewire\MyRequests;
use App\Livewire\ProfileChangeReview;
use App\Livewire\RolePermissions;
use App\Livewire\WorkflowEditor;
use App\Models\ApprovalAssignment;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\BalanceAdjustment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\ApprovalRouting;
use App\Services\Leave\LeaveRequests;
use App\Services\SlaEngine;
use App\Support\Access;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Someone with a built-in role (and an employee record) in the leave test company. */
function person(array $c, string $slug, array $extra = []): array
{
    $role = Role::withoutGlobalScopes()->where('company_id', $c['company']->id)->where('slug', $slug)->firstOrFail();
    $user = User::factory()->create(['company_id' => $c['company']->id, 'role_id' => $role->id]);
    $employee = $c['staff']->replicate()->fill($extra + ['user_id' => $user->id, 'employee_code' => 'E-'.uniqid(), 'work_email' => uniqid().'@x.com', 'display_name' => $slug, 'reporting_manager_id' => null]);
    $employee->save();

    return [$user, $employee];
}

function phoneChange(Employee $employee): ProfileChangeRequest
{
    return ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'reason' => 'New number', 'status' => 'pending',
        'changes' => [['key' => 'personal_phone', 'label' => 'Phone', 'current' => '', 'requested' => '+8801711111111', 'decision' => 'pending'],
            ['key' => 'personal_email', 'label' => 'Email', 'current' => '', 'requested' => 'a@b.co', 'decision' => 'pending']]]);
}

/** Let a process apply at once, for tests that are not about its approval. */
function withoutApproval(Company $company, string ...$processes): void
{
    foreach ($processes as $process) {
        ApprovalRule::shipped($company->id, $process)->keep(['mode' => 'direct']);
    }
}

/** An HR Administrator of a company. */
function hrUser(Company $company): User
{
    Role::ensureDefaults($company->id);

    $user = User::factory()->create(['company_id' => $company->id, 'role_id' => Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', 'admin')->value('id')]);
    // Requests that were on hold because there was no HR yet are looked at again every few minutes.
    app(ApprovalRouting::class)->reassignPending(companyId: $company->id);

    return $user;
}

/** Add actions to a role, each with a scope. @param array<string, string> $actions */
function allow(Role $role, array $actions): void
{
    $role->update(['grants' => array_map(fn ($scope) => ['scope' => $scope, 'custom' => []], $actions) + $role->configuration()['grants']]);
    User::$accessVersion++;
}

test('the new roles: HR Executive prepares but never approves or publishes, Auditor only looks', function () {
    $c = leaveCompany();
    [$executive] = person($c, 'hr-executive');
    [$auditor] = person($c, 'auditor');

    expect($executive->may('leave_application.approve', $c['staff']))->toBeFalse()
        ->and(ApprovalRouting::hrAdministrators($c['company']->id)->pluck('id'))->not->toContain($executive->id)
        ->and(collect($auditor->role->configuration()['grants'])->keys()->filter(fn ($k) => preg_match('/\.(create|edit|delete|approve|reject|publish|override|reassign|assign|lock|finalize)$/', $k))->values()->all())->toBe([]);

    // A draft holiday is fine; a live one needs "Publish".
    test()->actingAs($executive);
    $holiday = fn (bool $live) => Livewire::test(Leave\Holidays::class)->call('open')->set('form.name', 'Day')->set('form.date', '2026-03-26')->set('form.is_published', $live)->call('save');
    $holiday(true)->assertHasErrors();
    $holiday(false)->assertHasNoErrors();
    expect(Holiday::sole()->is_published)->toBeFalse();
    Livewire::test(DocumentTemplateBuilder::class)->call('publish')->assertForbidden();

    test()->actingAs($auditor);
    foreach (['audit', 'approval-rules', 'approval-monitoring', 'leave.requests'] as $page) {
        test()->get(route($page))->assertOk();
    }
    Livewire::test(WorkflowEditor::class, ['process' => 'leave'])->call('publish')->assertForbidden();
    Livewire::test(ApprovalRules::class)->call('changeMode', 'leave', 'direct')->assertForbidden();
});

test('field access hides groups of a profile, and one role never lends its fields to the people of another', function () {
    $c = leaveCompany();
    $c['staff']->profileRecord()->update(['data' => ['personal_phone' => '+8801999999999', 'emergency_name' => 'Aunt May']]);
    $c['managerUser']->role->update(['permissions' => array_values(array_diff($c['managerUser']->role->permissions, ['field_access.emergency']))]);
    $manager = $c['managerUser']->fresh();

    expect(Access::seesFields($manager, $c['staff'], 'contact'))->toBeTrue()
        ->and(Access::seesFields($manager, $c['staff'], 'emergency'))->toBeFalse()
        ->and(Access::seesFields($manager, $c['staff'], 'identity'))->toBeFalse()
        ->and(Access::seesFields($c['staffUser'], $c['staff'], 'emergency'))->toBeTrue();
    test()->actingAs($manager)->get(route('employees.show', $c['staff']))->assertOk()->assertSee('1999999999')->assertDontSee('Aunt May');

    // A second role shows ID documents, but only of the person's own team member: the reach of the first role does not apply.
    $other = Department::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'name' => 'Finance']);
    [, $outsider] = person($c, 'employee', ['department_id' => $other->id]);
    $wide = Role::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'name' => 'Reader', 'permissions' => ['employee_profiles.view'], 'scopes' => ['employee_profiles' => 'all']]);
    $narrow = Role::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'name' => 'ID checker', 'permissions' => ['employee_profiles.view', 'employee_profiles.sensitive'], 'scopes' => ['employee_profiles' => 'custom'],
        'custom_scope' => ['departments' => [], 'offices' => [], 'employees' => [$c['staff']->id]]]);
    $user = User::factory()->create(['company_id' => $c['company']->id, 'role_id' => $wide->id]);
    UserRole::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'user_id' => $user->id, 'role_id' => $narrow->id, 'kind' => 'permanent', 'status' => 'active', 'starts_on' => today(), 'reason' => 'x']);
    expect($user->can('view', $outsider))->toBeTrue()
        ->and(Access::seesFields($user, $outsider, 'identity'))->toBeFalse()
        ->and(Access::seesFields($user, $c['staff'], 'identity'))->toBeTrue();
});

test('the branch scope reaches one office, and a list of offices is saved on the role with its action', function () {
    $c = leaveCompany();
    [, $chittagong] = person($c, 'employee', ['office_city' => 'Chittagong']);
    [$user] = person($c, 'department-manager');
    $role = $user->role;
    allow($role, ['employee_directory.view' => 'branch']);
    expect($user->fresh()->may('employee_directory.view', $c['staff']))->toBeTrue()
        ->and($user->fresh()->may('employee_directory.view', $chittagong))->toBeFalse();

    test()->actingAs($c['super']);
    Livewire::test(RolePermissions::class, ['role' => $role->fresh()])->call('openScopes', 'employee_directory', 'branches')->call('applyPicked', 'employee_directory.view')->assertHasErrors('custom')
        ->set('custom.offices', ['Chittagong'])->call('applyPicked', 'employee_directory.view')->call('save')->assertHasNoErrors();
    User::$accessVersion++;
    expect($user->fresh()->may('employee_directory.view', $chittagong))->toBeTrue()
        ->and($user->fresh()->may('employee_directory.view', $c['staff']))->toBeFalse();
});

test('a special case changes the levels, and nobody is asked twice', function () {
    $c = leaveCompany();
    $routing = app(ApprovalRouting::class);
    test()->actingAs($c['super']);
    Livewire::test(WorkflowEditor::class, ['process' => 'leave'])->call('addCase')->call('publish')->assertHasErrors('cases.0.value')
        ->set('cases.0.value', '2')->set('cases.0.steps.0.type', 'hr_manager')->call('publish')->assertHasNoErrors();
    expect(ApprovalRule::sole()->version)->toBe(1)
        ->and(array_column($routing->steps($c['staff'], 'leave', ['days' => 3.0]), 'type'))->toBe(['hr_manager'])
        ->and(array_column($routing->steps($c['staff'], 'leave', ['days' => 2.0]), 'type'))->toBe(['reporting_manager', 'hr_representative']);

    // "Add another approver" keeps the normal levels.
    Livewire::test(WorkflowEditor::class, ['process' => 'leave'])->set('cases.0.action', 'add')->call('publish')->assertHasNoErrors();
    expect(array_column($routing->steps($c['staff'], 'leave', ['days' => 3.0]), 'type'))->toBe(['reporting_manager', 'hr_representative', 'hr_manager']);

    // The manager is also the HR Administrator here: one approval is enough.
    $c['staff']->update(['reporting_manager_id' => tap($c['staff']->replicate()->fill(['user_id' => $c['hr']->id, 'employee_code' => 'E-HR', 'work_email' => 'hr@x.com']))->save()->id]);
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');
    app(LeaveRequests::class)->decide($r->id, true, '', $c['hr']);
    expect($r->fresh()->status)->toBe('approved');
});

test('a draft changes nothing until it is published, waiting requests keep their levels, and bad levels are refused', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');

    test()->actingAs($c['super']);
    $editor = Livewire::test(WorkflowEditor::class, ['process' => 'leave'])->call('removeLevel', 1)->call('removeLevel', 0)->assertCount('steps', 1)
        ->set('steps.0.type', 'system_role')->call('saveDraft')->assertHasErrors('steps.0.role_id')
        ->set('steps.0.type', 'department_head')->call('saveDraft')->assertHasNoErrors();
    $rule = ApprovalRule::sole();
    expect($rule->draft)->not->toBeNull()->and($rule->definition()['steps'])->toHaveCount(2);
    $editor->set('tab', 'test')->set('testEmployee', (string) $c['staff']->id)->assertViewHas('result', fn ($t) => ! $t['levels'][0]['found'])->assertSee('Blocked')
        ->call('publish')->assertHasNoErrors();
    expect(array_column($rule->fresh()->definition()['steps'], 'type'))->toBe(['department_head'])->and($rule->versions()->count())->toBe(1)
        ->and(ApprovalAssignment::where('subject_id', $r->id)->sole()->route)->toHaveCount(2);

    for ($i = 0; $i < 6; $i++) {
        $editor->call('addLevel');
    }
    $editor->assertCount('steps', 5);
});

test('a setup that starts later, or is for some employees only, leaves the others on the standard path', function () {
    $c = leaveCompany();
    $routing = app(ApprovalRouting::class);
    test()->actingAs($c['super']);
    $editor = Livewire::test(WorkflowEditor::class, ['process' => 'leave'])->call('removeLevel', 0)->set('settings.from', '2026-03-01')->call('publish')->assertHasNoErrors();
    expect($routing->steps($c['staff'], 'leave'))->toHaveCount(2);
    test()->travelTo('2026-03-01 09:00');
    expect($routing->steps($c['staff'], 'leave'))->toHaveCount(1);

    $editor->set('settings.from', null)->set('settings.applies', 'employees')->call('publish')->assertHasErrors('settings.applies_values')
        ->set('settings.applies_values', [(string) $c['manager']->id])->call('publish')->assertHasNoErrors();
    expect($routing->steps($c['staff'], 'leave'))->toHaveCount(2)->and($routing->steps($c['manager'], 'leave'))->toHaveCount(1);
});

test('direct processing applies a request at once, a disabled process takes none, and deductions always need HR', function () {
    $c = leaveCompany();
    test()->actingAs($c['super']);
    Livewire::test(ApprovalRules::class)->call('changeMode', 'leave', 'direct')->assertHasNoErrors();
    test()->actingAs($c['staffUser']);
    expect(ask($c, '2026-02-10')->fresh()->status)->toBe('approved')->and(bal($c)['used'])->toBe(1.0);

    test()->actingAs($c['super']);
    Livewire::test(ApprovalRules::class)->call('changeMode', 'leave', 'disabled')->call('changeMode', 'deduction', 'direct')->assertForbidden();
    Livewire::test(WorkflowEditor::class, ['process' => 'deduction'])->call('removeLevel', 1)->set('steps.0.type', 'department_head')->call('publish')->assertHasErrors('process');
    test()->actingAs($c['staffUser']);
    expect(fn () => ask($c, '2026-02-11'))->toThrow(ValidationException::class, 'switched off');
});

test('a profile change with two levels is applied after the last one, and the first approver decides all of it', function () {
    $c = leaveCompany();
    test()->actingAs($c['super']);
    ApprovalRule::shipped($c['company']->id, 'personal_change')->publish(['steps' => [['type' => 'hr_representative'], ['type' => 'group', 'group' => 'management']]]);
    test()->actingAs($c['staffUser']);
    $request = phoneChange($c['staff']);

    test()->actingAs($c['hr']);
    $review = fn (array $keys) => Livewire::test(ProfileChangeReview::class)->set("selected.{$request->id}", $keys)->set("comment.{$request->id}", 'Checked')->call('decide', $request->id, 'approved');
    $review(['personal_phone'])->assertHasErrors("selected.{$request->id}");
    $review(['personal_phone', 'personal_email'])->assertHasNoErrors();
    expect($request->fresh()->status)->toBe('pending')->and($c['staff']->profileRecord()->fresh()->data['personal_phone'] ?? null)->toBeNull()
        ->and(ProfileChangeReview::reviewable($c['hr'])->where('status', 'pending')->count())->toBe(0);

    test()->actingAs($c['super']);
    $id = ApprovalAssignment::latest('id')->first()->id;
    Livewire::test(MyApprovals::class)->assertSee('Level 2 of 2')->call('approve', $id)->assertHasErrors('comment.a'.$id)->set('comment.a'.$id, 'Fine')->call('approve', $id);
    expect($request->fresh()->status)->toBe('approved')->and($c['staff']->profileRecord()->fresh()->data['personal_phone'])->toBe('+8801711111111');
});

test('the approver asks, the employee answers, and the approval starts again with the setup in force', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');
    app(LeaveRequests::class)->decide($r->id, true, 'Fine', $c['managerUser']);
    $a = ApprovalAssignment::latest('id')->first();

    test()->actingAs($c['hr']);
    Livewire::test(MyApprovals::class)->call('askInfo', $a->id)->assertHasErrors("comment.a{$a->id}")
        ->set("comment.a{$a->id}", 'Who covers for you?')->call('askInfo', $a->id)->assertHasNoErrors();
    expect(fn () => app(ApprovalRouting::class)->resubmit($a->fresh(), 'x', $c['managerUser']))->toThrow(HttpException::class);

    test()->actingAs($c['staffUser']);
    Livewire::test(MyRequests::class)->assertSee('Who covers for you?')->assertSee('Clarification')->call('resubmit', $a->id)->assertHasErrors("reply.{$a->id}")
        ->set("reply.{$a->id}", 'Rafi does')->call('resubmit', $a->id)->assertHasNoErrors();
    $now = ApprovalAssignment::where('status', 'pending')->sole();
    expect($now->step)->toBe(1)->and($now->info_reply)->toBe('Rafi does')->and($now->approver_id)->toBe($c['managerUser']->id);
});

test('a request is withdrawn with a reason, a draft is kept and sent later, and a rejected one leads to a new one', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $form = Livewire::test(Leave\MyLeave::class)->call('apply')->set('typeId', $c['casual']->id)->set('from', '2026-02-10')->set('to', '2026-02-10')->set('reason', 'Trip')->call('saveDraft')->assertHasNoErrors();
    $draft = LeaveRequest::sole();
    expect($draft->status)->toBe('draft')->and(ApprovalAssignment::count())->toBe(0)->and(bal($c)['pending'])->toBe(0.0);
    test()->actingAs($c['managerUser']);
    Livewire::test(Leave\TeamRequests::class)->assertDontSee('Trip');

    test()->actingAs($c['staffUser']);
    Livewire::withQueryParams(['from' => $draft->id])->test(Leave\MyLeave::class)->assertSet('reason', 'Trip')->call('submit')->assertHasNoErrors();
    $sent = LeaveRequest::sole();
    expect($sent->status)->toBe('pending')->and(bal($c)['pending'])->toBe(1.0);

    // Editing replaces the waiting request, on the same day.
    Livewire::withQueryParams(['from' => $sent->id])->test(Leave\MyLeave::class)->set('reason', 'Wedding')->call('submit')->assertHasNoErrors();
    $edited = LeaveRequest::latest('id')->first();
    expect($sent->fresh()->status)->toBe('withdrawn')->and($edited->replaces_id)->toBe($sent->id)->and(bal($c)['pending'])->toBe(1.0);

    app(LeaveRequests::class)->decide($edited->id, false, 'Busy week', $c['managerUser']);
    Livewire::test(MyRequests::class)->assertSee('Create new request');
    Livewire::withQueryParams(['from' => $edited->id])->test(Leave\MyLeave::class)->set('from', '2026-02-12')->set('to', '2026-02-12')->call('submit')->assertHasNoErrors();
    $new = LeaveRequest::latest('id')->first();
    expect($new->replaces_id)->toBe($edited->id)->and($edited->fresh()->status)->toBe('rejected');

    $a = ApprovalAssignment::where('status', 'pending')->sole();
    Livewire::test(MyRequests::class)->call('withdraw', $a->id)->assertHasErrors("reply.{$a->id}")->set("reply.{$a->id}", 'Plans changed')->call('withdraw', $a->id)->assertHasNoErrors();
    expect($new->fresh()->status)->toBe('withdrawn')->and($a->fresh()->note)->toBe('Plans changed')->and(bal($c)['pending'])->toBe(0.0);
});

test('monitoring reassigns to people who may approve, escalates, and only a Super Administrator overrides one level', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');
    $a = ApprovalAssignment::sole();
    test()->get(route('approval-monitoring'))->assertForbidden();

    [$employee] = person($c, 'employee');
    [$hr2] = person($c, 'admin');
    test()->actingAs($c['hr']);
    Livewire::test(ApprovalMonitoring::class)->assertSee('Staff S')->call('open', $a->id)->set('reason', 'Manager is ill')
        ->set('toUser', $employee->id)->call('reassign')->assertHasErrors('toUser')
        ->set('toUser', $c['staffUser']->id)->call('reassign')->assertHasErrors('toUser')
        ->set('toUser', $hr2->id)->call('reassign')->assertHasNoErrors();
    expect($a->fresh()->approver_id)->toBe($hr2->id)->and(app(ApprovalRouting::class)->canDecide($c['managerUser'], $a->fresh()))->toBeFalse();
    Livewire::test(ApprovalMonitoring::class)->call('open', $a->id)->set('reason', 'Very urgent')->call('escalate')->assertHasNoErrors();
    expect($a->fresh()->pool)->toBe('hr')->and($a->fresh()->history)->toHaveCount(2);
    Livewire::test(ApprovalMonitoring::class)->call('open', $a->id)->set('reason', 'Very urgent')->call('override')->assertForbidden();

    test()->actingAs($c['super']);
    Livewire::test(ApprovalMonitoring::class)->call('open', $a->id)->call('override')->assertHasErrors('reason')->set('reason', 'Urgent family matter')->call('override')->assertHasNoErrors();
    expect($r->fresh()->status)->toBe('pending')->and($a->fresh()->status)->toBe('approved')   // this level only
        ->and(AuditLog::where('event', 'Approval approved')->latest('id')->first()->changes['decided as'])->toContain('override');
});

test('a request nobody can approve is held, HR is told, and it moves on once somebody can', function () {
    $c = leaveCompany();
    $c['staff']->update(['reporting_manager_id' => null]);
    test()->actingAs($c['staffUser']);
    ask($c, '2026-02-10');
    $a = ApprovalAssignment::sole();
    expect($a->isBlocked())->toBeTrue()->and($c['hr']->notifications()->get()->pluck('data.title')->first())->toContain('on hold');
    test()->actingAs($c['hr']);
    Livewire::test(ApprovalMonitoring::class)->set('status', 'blocked')->assertSee('Staff S');

    $c['staff']->department()->update(['head_id' => $c['manager']->id]);
    allow($c['managerUser']->role, ['leave_application.approve' => 'department']);
    app(SlaEngine::class)->run();
    expect($a->fresh()->approver_id)->toBe($c['managerUser']->id);
});

test('whoever asks for a balance adjustment never decides it, whatever their role', function () {
    $c = leaveCompany();
    [$hr2] = person($c, 'admin');
    test()->actingAs($c['hr']);
    Livewire::test(Leave\Adjustments::class)->set(['employeeId' => $c['staff']->id, 'typeId' => $c['casual']->id, 'days' => 1, 'reason' => 'Correction'])->call('save')->assertHasNoErrors();
    $a = ApprovalAssignment::sole();
    $routing = app(ApprovalRouting::class);
    expect($routing->canDecide($c['hr'], $a))->toBeFalse()->and($routing->canDecide($hr2, $a))->toBeTrue();
    test()->actingAs($hr2);
    Livewire::test(MyApprovals::class)->set('comment.a'.$a->id, 'Fine')->call('approve', $a->id);
    expect(BalanceAdjustment::sole()->status)->toBe('approved');
});

test('the access preview shows what someone may do and stays inside the company', function () {
    $c = leaveCompany();
    test()->actingAs($c['super']);
    Livewire::test(AccessPreview::class)->set('asUser', $c['managerUser']->id)->set('target', $c['staff']->id)->assertSee('Line Manager')->assertViewHas('report', fn ($r) => $r !== null);
    $foreign = User::factory()->create(['company_id' => Company::create(['name' => 'B', 'code' => 'B'])->id]);
    Livewire::test(AccessPreview::class)->set('asUser', $foreign->id)->assertViewHas('user', null);
});
