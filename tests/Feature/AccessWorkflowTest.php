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
use App\Models\ApprovalAssignment;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\BalanceAdjustment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\ApprovalRouting;
use App\Services\Leave\LeaveRequests;
use App\Support\Access;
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

test('the new roles: HR Executive prepares but never approves or publishes, Auditor only looks', function () {
    $c = leaveCompany();
    [$executive] = person($c, 'hr-executive');
    [$auditor] = person($c, 'auditor');

    expect($executive->hasPermission('leave_requests.approve'))->toBeFalse()
        ->and($executive->hasPermission('employee_profiles.sensitive'))->toBeFalse()
        ->and(ApprovalRouting::hrApprovers('leave_requests', $c['company']->id)->pluck('id'))->not->toContain($executive->id)
        ->and(collect($auditor->role->permissions)->filter(fn ($k) => preg_match('/\.(create|update|delete|approve|publish|override|reassign|invite)$/', $k))->values()->all())->toBe(['profile.update', 'my_leave.create', 'my_attendance.create']);

    // A draft holiday is fine; a live one needs "Publish".
    test()->actingAs($executive);
    $holiday = fn (bool $live) => Livewire::test(Leave\Holidays::class)->call('open')->set('form.name', 'Day')->set('form.date', '2026-03-26')->set('form.is_published', $live)->call('save');
    $holiday(true)->assertHasErrors();
    $holiday(false)->assertHasNoErrors();
    expect(Holiday::sole()->is_published)->toBeFalse();
    Livewire::test(DocumentTemplateBuilder::class)->call('publish')->assertForbidden();

    test()->actingAs($auditor);
    foreach (['audit', 'users', 'roles', 'approval-rules', 'approval-monitoring', 'access-preview', 'leave.requests'] as $page) {
        test()->get(route($page))->assertOk();
    }
    Livewire::test(ApprovalRules::class)->call('publish')->assertForbidden();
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

test('the branch scope reaches one office, and a custom scope is saved on the role with what it covers', function () {
    $c = leaveCompany();
    [, $chittagong] = person($c, 'employee', ['office_city' => 'Chittagong']);
    [$user] = person($c, 'department-manager');
    $role = $user->role;
    $role->update(['scopes' => ['employee_profiles' => 'branch'] + $role->scopes]);
    expect(Access::reaches($user->fresh(), $c['staff'], 'employee_profiles'))->toBeTrue()
        ->and(Access::reaches($user->fresh(), $chittagong, 'employee_profiles'))->toBeFalse();

    test()->actingAs($c['super']);
    Livewire::test(RolePermissions::class, ['role' => $role])->set('scopes.employee_profiles', 'custom')->call('save')->assertHasErrors('custom')
        ->set('custom.offices', ['Chittagong'])->set('reason', 'Covers the port office')->call('save')->assertHasNoErrors();
    expect($role->fresh()->custom_scope['offices'])->toBe(['Chittagong'])
        ->and(Access::reaches($user->fresh(), $chittagong, 'employee_profiles'))->toBeTrue()
        ->and(Access::reaches($user->fresh(), $c['staff'], 'employee_profiles'))->toBeFalse();
});

test('a department head goes to the Super Admin, a special case changes the steps, and nobody is asked twice', function () {
    $c = leaveCompany();
    $routing = app(ApprovalRouting::class);
    $c['staff']->department()->update(['head_id' => $c['manager']->id]);
    expect($routing->steps($c['manager'], 'leave_requests')[0]['type'])->toBe('super_admin');

    test()->actingAs($c['super']);
    Livewire::test(ApprovalRules::class)->call('addCase')
        ->set('form.cases.1.name', 'Long leave')->set('form.cases.1.field', 'days')->set('form.cases.1.value', '2')
        ->set('form.cases.1.steps.0.type', 'super_admin')->call('publish')->assertHasNoErrors();
    $rule = ApprovalRule::sole();
    expect($rule->version)->toBe(1)->and($routing->steps($c['staff'], 'leave_requests', ['days' => 3])[0]['type'])->toBe('super_admin')
        ->and($routing->steps($c['staff'], 'leave_requests', ['days' => 2])[0]['type'])->toBe('reporting_manager');

    // The manager is also an HR approver here: one approval is enough.
    $c['staff']->update(['reporting_manager_id' => tap($c['staff']->replicate()->fill(['user_id' => $c['hr']->id, 'employee_code' => 'E-HR', 'work_email' => 'hr@x.com']))->save()->id]);
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');
    app(LeaveRequests::class)->decide($r->id, true, '', $c['hr']);
    expect($r->fresh()->status)->toBe('approved');
});

test('a draft changes nothing until it is published, waiting requests keep their steps, and bad steps are refused', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');

    test()->actingAs($c['super']);
    $editor = Livewire::test(ApprovalRules::class)->call('removeStep', 1)->set('form.steps.0.type', 'system_role')->call('saveDraft')->assertHasErrors('form.steps.0.role_id')
        ->set('form.steps.0.type', 'department_head')->call('saveDraft')->assertHasNoErrors();
    $rule = ApprovalRule::sole();
    expect($rule->draft)->not->toBeNull()->and(count($rule->definition()['steps']))->toBe(2);
    $editor->set('tryEmployee', $c['staff']->id)->assertSee('HR Representative (backup)')->call('publish')->assertHasNoErrors();
    expect($rule->fresh()->definition()['steps'][0]['type'])->toBe('department_head')->and($rule->fresh()->version)->toBe(2)
        ->and(ApprovalAssignment::where('subject_id', $r->id)->sole()->route)->toHaveCount(2);
    $editor->call('restore', 1)->call('publish');
    expect(count($rule->fresh()->definition()['steps']))->toBe(2)->and($rule->versions()->count())->toBe(3);
});

test('a workflow that needs no approval applies the request at once', function () {
    $c = leaveCompany();
    test()->actingAs($c['super']);
    Livewire::test(ApprovalRules::class)->set('form.required', false)->call('publish')->assertHasNoErrors();
    test()->actingAs($c['staffUser']);
    expect(ask($c, '2026-02-10')->fresh()->status)->toBe('approved')->and(bal($c)['used'])->toBe(1.0);

    // A balance adjustment can never skip approval.
    test()->actingAs($c['super']);
    Livewire::test(ApprovalRules::class)->call('choose', 'balance_adjustments')->set('form.required', false)->call('publish');
    expect(ApprovalRule::where('workflow', 'balance_adjustments')->sole()->required)->toBeTrue();
});

test('a profile change with two steps is applied after the last one, and the first approver decides all of it', function () {
    $c = leaveCompany();
    ApprovalRule::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'workflow' => 'profile_changes', 'approver_type' => 'hr_representative',
        'steps' => [['type' => 'hr_representative'], ['type' => 'super_admin']]]);
    $request = phoneChange($c['staff']);

    test()->actingAs($c['hr']);
    Livewire::test(ProfileChangeReview::class)->set("selected.{$request->id}", ['personal_phone'])->call('decide', $request->id, 'approved')->assertHasErrors("selected.{$request->id}");
    Livewire::test(ProfileChangeReview::class)->set("selected.{$request->id}", ['personal_phone', 'personal_email'])->call('decide', $request->id, 'approved')->assertHasNoErrors();
    expect($request->fresh()->status)->toBe('pending')->and($c['staff']->profileRecord()->fresh()->data['personal_phone'] ?? null)->toBeNull()
        ->and(ProfileChangeReview::reviewable($c['hr'])->where('status', 'pending')->count())->toBe(0);

    test()->actingAs($c['super']);
    Livewire::test(MyApprovals::class)->assertSee('step 2 of 2')->call('approve', ApprovalAssignment::latest('id')->first()->id);
    expect($request->fresh()->status)->toBe('approved')->and($c['staff']->profileRecord()->fresh()->data['personal_phone'])->toBe('+8801711111111');
});

test('the approver asks, the employee answers, and only the employee can', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    ask($c, '2026-02-10');
    $a = ApprovalAssignment::sole();

    test()->actingAs($c['managerUser']);
    Livewire::test(MyApprovals::class)->call('askInfo', $a->id)->assertHasErrors("comment.a{$a->id}")
        ->set("comment.a{$a->id}", 'Who covers for you?')->call('askInfo', $a->id)->assertHasNoErrors();
    expect(fn () => app(ApprovalRouting::class)->replyInfo($a->fresh(), 'x', $c['managerUser']))->toThrow(HttpException::class);

    test()->actingAs($c['staffUser']);
    Livewire::test(MyRequests::class)->assertSee('Who covers for you?')->assertSee('With '.$c['managerUser']->name)
        ->set("reply.{$a->id}", 'Rafi does')->call('answer', $a->id)->assertHasNoErrors();
    expect($a->fresh()->info_reply)->toBe('Rafi does')->and($a->fresh()->status)->toBe('pending');
});

test('monitoring reassigns and overrides with a reason, never for yourself, and leaves Super Admin matters alone', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');
    $a = ApprovalAssignment::sole();
    test()->get(route('approval-monitoring'))->assertForbidden();

    [$other] = person($c, 'employee');
    test()->actingAs($c['hr']);
    Livewire::test(ApprovalMonitoring::class)->assertSee('Staff S')->call('open', $a->id, 'reassign')->set('toUser', $c['staffUser']->id)->set('reason', 'Manager is ill')->call('reassign')->assertHasErrors('toUser')
        ->set('toUser', $other->id)->call('reassign')->assertHasNoErrors();
    expect($a->fresh()->approver_id)->toBe($other->id)->and(app(ApprovalRouting::class)->canDecide($c['managerUser'], $a->fresh()))->toBeFalse();
    Livewire::test(ApprovalMonitoring::class)->call('open', $a->id, 'approve')->call('override')->assertHasErrors('reason')->set('reason', 'Urgent family matter')->call('override')->assertHasNoErrors();
    expect($r->fresh()->status)->toBe('approved')
        ->and(AuditLog::where('event', 'Approval approved')->latest('id')->first()->changes['decided as'])->toContain('override');

    // HR's own request waits for a Super Admin: another HR approver can neither take it over nor decide it.
    [$hr2, $hr2Employee] = person($c, 'admin');
    phoneChange($hr2Employee);
    $theirs = ApprovalAssignment::latest('id')->first();
    expect($theirs->resolved_as)->toBe('super_admin');
    $routing = app(ApprovalRouting::class);
    expect($routing->mayOverride($c['hr'], $theirs))->toBeFalse()->and($routing->mayOverride($hr2, $theirs))->toBeFalse()->and($routing->mayOverride($c['super'], $theirs))->toBeTrue();
});

test('whoever asks for a balance adjustment never decides it, whatever their role', function () {
    $c = leaveCompany();
    [$hr2] = person($c, 'admin');
    test()->actingAs($c['hr']);
    Livewire::test(Leave\Adjustments::class)->set(['employeeId' => $c['staff']->id, 'typeId' => $c['casual']->id, 'days' => 1, 'reason' => 'Correction'])->call('save')->assertHasNoErrors();
    $a = ApprovalAssignment::sole();
    $routing = app(ApprovalRouting::class);
    expect($routing->canDecide($c['hr'], $a))->toBeFalse()->and($routing->mayOverride($c['hr'], $a))->toBeFalse()->and($routing->canDecide($hr2, $a))->toBeTrue();
    test()->actingAs($hr2);
    Livewire::test(MyApprovals::class)->call('approve', $a->id);
    expect(BalanceAdjustment::sole()->status)->toBe('approved');
});

test('the access preview shows what someone reaches and stays inside the company', function () {
    $c = leaveCompany();
    test()->actingAs($c['super']);
    Livewire::test(AccessPreview::class)->set('userId', $c['managerUser']->id)->set('employeeId', $c['staff']->id)
        ->assertSee('Line Manager')->assertViewHas('opens', true)->assertViewHas('fields', fn ($f) => $f['contact']['sees'] && ! $f['identity']['sees']);
    $foreign = User::factory()->create(['company_id' => Company::create(['name' => 'B', 'code' => 'B'])->id]);
    Livewire::test(AccessPreview::class)->set('userId', $foreign->id)->assertViewHas('user', null);
});
