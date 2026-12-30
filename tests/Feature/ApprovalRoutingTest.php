<?php

use App\Livewire\ApprovalDelegations;
use App\Livewire\DepartmentSetup;
use App\Livewire\DocumentAssign;
use App\Livewire\EmployeeDirectory;
use App\Livewire\EmployeeForm;
use App\Livewire\MyApprovals;
use App\Livewire\ProfileChangeReview;
use App\Livewire\RejectedChanges;
use App\Livewire\ReportingLines;
use App\Livewire\RoleManager;
use App\Livewire\SlaPolicies;
use App\Livewire\UserManager;
use App\Models\ApprovalAssignment;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\ProfileChangeRequest;
use App\Models\ReportingLineChange;
use App\Models\Role;
use App\Models\SlaEvent;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccessApprovals;
use App\Services\ApprovalRouting;
use App\Services\SlaEngine;
use App\Support\Access;
use App\Support\ApprovalChain;
use App\Support\NotificationLink;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/** Company with a Super Admin, an HR admin, a line manager with their report, and a Department Head. */
function routingCompany(): array
{
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);
    $role = fn (string $slug) => Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->first();
    $user = fn (string $slug) => User::factory()->create(['company_id' => $company->id, 'role_id' => $role($slug)->id]);
    $super = $user('super-admin');
    $hr = $user('admin');
    $managerUser = $user('line-manager');
    $reportUser = $user('employee');
    $headUser = $user('line-manager');
    $dept = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Engineering']);
    $pos = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'Engineer']);
    $emp = fn (?User $u, string $name) => Employee::withoutGlobalScopes()->create([
        'company_id' => $company->id, 'employee_code' => 'E-'.uniqid(), 'display_name' => $name, 'work_email' => uniqid().'@x.com', 'department_id' => $dept->id, 'position_id' => $pos->id,
        'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $u?->id,
    ]);
    $manager = $emp($managerUser, 'Manager M');
    $head = $emp($headUser, 'Head H');
    $report = $emp($reportUser, 'Report R');
    $report->update(['reporting_manager_id' => $manager->id]);
    $dept->update(['head_id' => $head->id]);

    return compact('company', 'super', 'hr', 'managerUser', 'reportUser', 'headUser', 'dept', 'manager', 'head', 'report');
}

test('the approver chain goes line manager, cover, HOD, then HR, and skips people who are away', function () {
    extract(routingCompany());
    expect(collect(ApprovalChain::for($report))->pluck('role')->all())->toBe(['line_manager', 'hod', 'hr']);

    $cover = User::factory()->create(['company_id' => $company->id, 'role_id' => $hr->role_id]);
    ApprovalDelegation::withoutGlobalScopes()->create(['company_id' => $company->id, 'approver_id' => $managerUser->id, 'delegate_id' => $cover->id,
        'starts_on' => today(), 'ends_on' => today()->addDays(3), 'scope' => 'all']);
    $roles = collect(ApprovalChain::for($report->fresh()))->pluck('role')->all();
    expect($roles)->toBe(['line_manager', 'delegate', 'hod', 'hr'])
        ->and(ApprovalChain::isAway($managerUser))->toBeTrue()
        ->and(ApprovalChain::escalationTarget($report, 'profile_changes', 'line_manager')?->id)->toBe($cover->id);
});

test('a delegate gets only the covered workflow permissions, only during the dates, never Super Admin powers', function () {
    extract(routingCompany());
    $managerUser->role->update(['permissions' => [...$managerUser->role->permissions, 'profile_changes.approve']]);
    $delegate = $reportUser;
    expect($delegate->fresh()->hasPermission('profile_changes.approve'))->toBeFalse();

    $d = ApprovalDelegation::withoutGlobalScopes()->create(['company_id' => $company->id, 'approver_id' => $managerUser->id, 'delegate_id' => $delegate->id,
        'starts_on' => today(), 'ends_on' => today()->addDay(), 'scope' => 'all']);
    $fresh = $delegate->fresh();
    expect($fresh->hasPermission('profile_changes.approve'))->toBeTrue()
        ->and($fresh->scopeFor('profile_changes'))->toBe('team')
        ->and($fresh->hasPermission('grades.update'))->toBeFalse()
        ->and($fresh->rank())->toBe(10);

    $d->update(['starts_on' => today()->addDays(2), 'ends_on' => today()->addDays(5)]);
    expect($delegate->fresh()->hasPermission('profile_changes.approve'))->toBeFalse();

    // Super Admin decisions can never be delegated.
    test()->actingAs($hr);
    $hr->role->update(['permissions' => [...$hr->role->permissions, 'delegations.create']]);
    test()->actingAs($super);
    Livewire::test(ApprovalDelegations::class)->call('open')->set('approverId', $super->id)->set('delegateId', $hr->id)->call('save')->assertHasErrors('approverId');
});

test('two people covering for each other does not loop', function () {
    extract(routingCompany());
    foreach ([[$managerUser, $reportUser], [$reportUser, $managerUser]] as [$a, $b]) {
        ApprovalDelegation::withoutGlobalScopes()->create(['company_id' => $company->id, 'approver_id' => $a->id, 'delegate_id' => $b->id, 'starts_on' => today(), 'ends_on' => today()->addDay(), 'scope' => 'all']);
    }
    expect($managerUser->fresh()->hasPermission('directory.view'))->toBeTrue();
});

test('reporting lines save with a reason and history, refuse loops and future dates, and show who decides', function () {
    extract(routingCompany());
    test()->actingAs($super);
    $other = Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-9', 'display_name' => 'Other O', 'work_email' => 'o@x.com', 'department_id' => $dept->id, 'position_id' => Employee::first()->position_id,
        'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active']);

    $c = Livewire::test(ReportingLines::class)->call('edit', $manager->id)->set('primaryId', $report->id)->set('reason', 'Restructure')->call('save');
    $c->assertHasErrors('primaryId'); // the report cannot become their manager's manager

    Livewire::test(ReportingLines::class)->call('edit', $report->id)->set('primaryId', $other->id)->set('secondaryId', $head->id)->set('reason', 'Team move')
        ->set('effectiveDate', today()->addDay()->toDateString())->call('save')->assertHasErrors('effectiveDate');
    Livewire::test(ReportingLines::class)->call('edit', $report->id)->set('primaryId', $other->id)->set('secondaryId', $other->id)->set('reason', 'Team move')->call('save')->assertHasErrors('secondaryId');
    Livewire::test(ReportingLines::class)->call('edit', $report->id)->set('primaryId', $other->id)->set('secondaryId', $head->id)->set('reason', 'Team move')->call('save')->assertHasNoErrors();

    $r = $report->fresh();
    expect($r->reporting_manager_id)->toBe($other->id)->and($r->secondary_manager_id)->toBe($head->id)
        ->and(ReportingLineChange::where('employee_id', $report->id)->first()->after['primary'])->toBe('Other O');
    test()->get(route('reporting-lines'))->assertOk()->assertSee('Other O')->assertSee('Report R');
    Livewire::test(ReportingLines::class)->call('edit', $report->id)->assertSee('Backup / Fallback Approver Preview');
    Livewire::test(ReportingLines::class)->call('export')->assertFileDownloaded();
});

test('department heads are saved, must differ from the backup, and need org structure permission', function () {
    extract(routingCompany());
    test()->actingAs($super);
    Livewire::test(DepartmentSetup::class)->call('open', $dept->id)->set('backupId', $head->id)->call('save')->assertHasErrors('backupId');
    Livewire::test(DepartmentSetup::class)->call('open', $dept->id)->set('backupId', $manager->id)->set('location', 'HQ Dhaka')->set('syncApprovals', false)->call('save')->assertHasNoErrors();
    $d = $dept->fresh();
    expect($d->backup_head_id)->toBe($manager->id)->and($d->location)->toBe('HQ Dhaka')->and($d->sync_approvals)->toBeFalse();
    test()->get(route('departments'))->assertOk()->assertSee('Head H')->assertSee('Manager M');
    Livewire::test(DepartmentSetup::class)->call('export')->assertFileDownloaded();

    test()->actingAs($reportUser);
    test()->get(route('departments'))->assertForbidden();
});

test('delegation rules save, notify the delegate and show on the page', function () {
    extract(routingCompany());
    $managerUser->role->update(['permissions' => [...$managerUser->role->permissions, 'profile_changes.approve']]);
    test()->actingAs($super);
    Livewire::test(ApprovalDelegations::class)->call('open')->set('approverId', $managerUser->id)->set('delegateId', $managerUser->id)->call('save')->assertHasErrors('delegateId');
    Livewire::test(ApprovalDelegations::class)->call('open')->set('approverId', $managerUser->id)->set('delegateId', $hr->id)
        ->set('startsOn', today()->toDateString())->set('endsOn', today()->addDays(5)->toDateString())->call('save')->assertHasNoErrors();
    expect(ApprovalDelegation::count())->toBe(1)->and($hr->notifications()->count())->toBe(1);
    test()->get(route('delegations'))->assertOk()->assertSee('Active')->assertSee('All approvals');
    Livewire::test(ApprovalDelegations::class)->call('toggle', ApprovalDelegation::first()->id);
    expect(ApprovalDelegation::first()->is_active)->toBeFalse()
        ->and($hr->notifications()->get()->pluck('data.title'))->toContain('Cover no longer needed');
});

test('SLA: waiting approvals are reminded, then escalated once, weekends skipped, and logged', function () {
    extract(routingCompany());
    test()->actingAs($super);
    Livewire::test(SlaPolicies::class)->call('open')->set('step', 'Level 1')->set('thresholdHours', 48)->set('reminderHours', 60)->set('escalateTo', 'hod')->call('save')->assertHasErrors('reminderHours');
    Livewire::test(SlaPolicies::class)->call('open')->set('step', 'Level 1: Direct Line Manager')->set('thresholdHours', 48)->set('reminderHours', 24)->set('escalateTo', 'hod')->call('save')->assertHasNoErrors();
    $policy = SlaPolicy::firstOrFail();

    $request = ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'x', 'changes' => [], 'status' => 'pending']);
    $request->forceFill(['created_at' => now()->subHours(30)])->save();
    $engine = app(SlaEngine::class);
    $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0)); // a Wednesday
    $request->forceFill(['created_at' => now()->subHours(30)])->save();

    expect($engine->run())->toBe([1, 0])->and($engine->run())->toBe([0, 0]);          // reminder once
    // Only whoever can decide it is reminded: HR, not the line manager.
    expect($hr->notifications()->where('type', 'sla-alert')->count())->toBe(1)
        ->and($managerUser->notifications()->where('type', 'sla-alert')->count())->toBe(0);
    $request->forceFill(['created_at' => now()->subHours(50)])->save();
    expect($engine->run())->toBe([0, 1])->and($engine->run())->toBe([0, 0]);          // escalation once
    expect($headUser->notifications()->where('type', 'sla-alert')->count())->toBe(1)
        ->and(SlaEvent::where('type', 'escalated')->first()->to_user_id)->toBe($headUser->id)
        ->and(AuditLog::where('event', 'Approval escalated')->count())->toBe(1);

    // The clock skips Saturday and Sunday.
    $friday = now()->startOfWeek()->addDays(4)->setTime(17, 0);
    expect($engine->waitedHours($friday, $friday->copy()->addDays(3), true))->toBe(24)
        ->and($engine->waitedHours($friday, $friday->copy()->addDays(3), false))->toBe(72);
});

test('an escalation goes to the next person present when the chosen one is away', function () {
    extract(routingCompany());
    ApprovalDelegation::withoutGlobalScopes()->create(['company_id' => $company->id, 'approver_id' => $headUser->id, 'delegate_id' => $hr->id, 'starts_on' => today(), 'ends_on' => today()->addDay(), 'scope' => 'all']);
    $target = ApprovalChain::escalationTarget($report, 'profile_changes', 'hod');
    expect($target?->id)->toBe($hr->id);
});

test('the new screens open for Super Admin and Admin and the SLA settings can be switched', function () {
    extract(routingCompany());
    test()->actingAs($super);
    foreach (['reporting-lines', 'departments', 'delegations', 'sla', 'roles'] as $route) {
        test()->get(route($route))->assertOk();
    }
    Livewire::test(SlaPolicies::class)->call('setting', 'skip_weekends', false)->call('saveWarnHours', 6);
    expect($company->fresh()->approvalSettings())->toMatchArray(['skip_weekends' => false, 'warn_before_hours' => 6]);
    Livewire::test(SlaPolicies::class)->call('runCheck')->assertSee('Check finished');

    test()->actingAs($hr->fresh());
    test()->get(route('sla'))->assertOk();
    Livewire::test(SlaPolicies::class)->call('runCheck')->assertForbidden();
    test()->actingAs($reportUser);
    test()->get(route('sla'))->assertForbidden();
});

test('a department head, or a manager given a department, leads the whole department as their team', function () {
    extract(routingCompany());
    $second = Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-8', 'display_name' => 'Second S', 'work_email' => 's@x.com',
        'department_id' => $dept->id, 'position_id' => $report->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active']);

    // Head H heads Engineering: sees Manager M, Report R and Second S, not themself.
    expect(Access::teamQuery($headUser)->pluck('display_name')->sort()->values()->all())->toBe(['Manager M', 'Report R', 'Second S']);
    // A line manager leads their own department too (the whole of Engineering).
    expect(Access::teamQuery($managerUser)->pluck('display_name')->sort()->values()->all())->toBe(['Head H', 'Report R', 'Second S']);

    // Choosing a department when the role is given widens the team.
    $managerRole = $managerUser->role;
    $other = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Finance']);
    $stranger = Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-7', 'display_name' => 'Fin F', 'work_email' => 'f@x.com',
        'department_id' => $other->id, 'position_id' => $report->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active']);
    expect(Access::reaches($managerUser, $stranger, 'employee_profiles'))->toBeFalse();
    UserRole::withoutGlobalScopes()->create(['company_id' => $company->id, 'user_id' => $managerUser->id, 'role_id' => $managerRole->id, 'kind' => 'permanent',
        'status' => 'active', 'starts_on' => today(), 'department_id' => $other->id, 'reason' => 'x']);
    User::$accessVersion++;
    expect(Access::teamQuery($managerUser->fresh())->pluck('display_name')->sort()->values()->all())->toBe(['Fin F', 'Head H', 'Report R', 'Second S'])
        ->and(Access::reaches($managerUser->fresh(), $stranger, 'employee_profiles'))->toBeTrue();
});

test('the department can be chosen when a role is requested', function () {
    extract(routingCompany());
    test()->actingAs($super);
    $employeeRole = Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', 'line-manager')->first();
    Livewire::test(UserManager::class)->call('openAssign', $reportUser->id)->set('roleId', (string) $employeeRole->id)->set('kind', 'permanent')
        ->set('departmentId', (string) $dept->id)->set('reason', 'Leads engineering')->call('submit')->assertHasNoErrors();
    expect(UserRole::withoutGlobalScopes()->where('user_id', $reportUser->id)->first()->department_id)->toBe($dept->id);
});

test('Admin cannot be offered the Super Admin role or Super Admin people, and the Assign button is hidden', function () {
    extract(routingCompany());
    $hr->role->update(['permissions' => [...$hr->role->permissions, 'users.view', 'users.update', 'roles.view']]);
    test()->actingAs($hr->fresh());
    $superRole = $super->role;
    expect(app(AccessApprovals::class)->canGive($hr, $superRole))->toBeFalse()
        ->and(app(AccessApprovals::class)->canGive($hr, $hr->role))->toBeFalse()
        ->and(app(AccessApprovals::class)->refusal($hr, $super, $managerUser->role, 'permanent'))->not->toBeNull();
    Livewire::test(RoleManager::class)->assertDontSee('assign='.$superRole->id.'"', false);
    $c = Livewire::test(UserManager::class)->call('openAssign');
    expect($c->viewData('assignableRoles')->pluck('slug')->all())->not->toContain('super-admin', 'admin');

    // Even a Super Admin cannot add an extra role to another Super Admin: they already have everything.
    test()->actingAs($super);
    expect(app(AccessApprovals::class)->refusal($super, User::factory()->create(['company_id' => $company->id, 'role_id' => $superRole->id, 'is_active' => true]), $managerUser->role, 'permanent'))
        ->toContain('already has full access');
});

test('a profile change goes to HR first, and to Super Admin only when no HR approver can decide', function () {
    extract(routingCompany());
    $request = fn ($employee) => ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id, 'reason' => 'x', 'changes' => [], 'status' => 'pending']);
    // HR reviewers get "awaiting review"; a request routed to one person gets "approval assigned".
    $count = fn (User $u) => $u->notifications()->whereIn('type', ['profile-change-submitted', 'approval-assigned'])->count();

    $request($manager);
    expect($count($hr))->toBe(1)->and($count($super))->toBe(0);

    // The HR person's own change cannot go to themself, so it falls to the Super Admin.
    $hrEmployee = Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-6', 'display_name' => 'Hr H', 'work_email' => 'h@x.com',
        'department_id' => $dept->id, 'position_id' => $report->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $hr->id]);
    $request($hrEmployee);
    expect($count($super))->toBe(1)->and($count($hr))->toBe(1);
});

test('directory circles: an engineer sees their position as team and Engineering as department; a manager leads the department', function () {
    extract(routingCompany());
    $qa = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'QA Engineer']);
    $make = fn (string $name, int $positionId, ?User $u = null) => Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-'.uniqid(), 'display_name' => $name,
        'work_email' => uniqid().'@x.com', 'department_id' => $dept->id, 'position_id' => $positionId, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $u?->id]);
    $make('Peer P', $report->position_id);
    $make('Tester T', $qa->id);

    $names = fn (User $u, string $circle) => Access::circle($u, $circle)->pluck('display_name')->sort()->values()->all();
    // Report R (an employee) is a Engineer: their team is the other Engineers, their department is all of Engineering.
    expect($names($reportUser, 'team'))->toBe(['Head H', 'Manager M', 'Peer P'])
        ->and($names($reportUser, 'department'))->toBe(['Head H', 'Manager M', 'Peer P', 'Report R', 'Tester T'])
        ->and($names($managerUser, 'team'))->toBe(['Head H', 'Peer P', 'Report R', 'Tester T']);
    // Grouping is only for browsing: the employee still cannot open a peer's profile.
    expect($reportUser->can('view', Employee::where('display_name', 'Peer P')->first()))->toBeFalse();

    test()->actingAs($reportUser);
    Livewire::test(EmployeeDirectory::class)->call('setCircle', 'team')->assertViewHas('employees', fn ($p) => $p->total() === 3)
        ->call('setCircle', 'department')->call('setLayout', 'org')->assertSee('Engineering')->assertSee('QA Engineer');
});

test('a rejected change asks the employee to act, keeps the profile below 100%, and can go to a second review', function () {
    extract(routingCompany());
    $employee = $report;
    $request = ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id, 'reason' => 'Name fix', 'status' => 'pending',
        'changes' => [['key' => 'first_name', 'label' => 'Personal / First name', 'current' => 'Report', 'requested' => 'Reporter', 'decision' => 'pending']]]);

    test()->actingAs($hr);
    Livewire::test(ProfileChangeReview::class)->set('selected.'.$request->id, ['first_name'])->set('comment.'.$request->id, 'Does not match the NID')->call('decide', $request->id, 'rejected');
    $request->refresh();
    expect($request->status)->toBe('rejected')->and($request->follow_up)->toBe('open')
        ->and($reportUser->notifications()->get()->filter(fn ($n) => str_starts_with($n->data['title'] ?? '', 'Action needed'))->count())->toBe(1)
        ->and(array_key_exists('Fix rejected profile changes', $employee->fresh()->onboardingSteps()))->toBeTrue();

    // The second reviewer is the Super Admin (ranked above the Admin who rejected).
    expect($request->secondReviewers()->pluck('id')->all())->toBe([$super->id]);
    test()->actingAs($reportUser);
    Livewire::test(RejectedChanges::class, ['employeeId' => $employee->id])->call('startAppeal', $request->id)->set('note', 'Too short')->call('appeal')->assertHasErrors('note')
        ->set('note', 'My NID was renewed with this spelling, I can upload it.')->call('appeal')->assertHasNoErrors();
    expect($request->fresh()->follow_up)->toBe('appealed')->and($super->notifications()->where('type', 'profile-change-appeal')->count())->toBe(1);

    // HR (the first reviewer) cannot decide the appeal; the Super Admin keeps it, so it goes back to the employee.
    test()->actingAs($super);
    Livewire::test(ProfileChangeReview::class)->assertSee('Second review asked')->call('uphold', $request->id)->assertHasErrors()
        ->set('appealReply.'.$request->id, 'Please upload the renewed NID first.')->call('uphold', $request->id);
    expect($request->fresh()->follow_up)->toBe('open')->and($request->fresh()->appeal_reply)->toContain('renewed NID');

    // Sending the field again settles it, and the task disappears.
    ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id, 'reason' => 'Again', 'status' => 'pending',
        'changes' => [['key' => 'first_name', 'label' => 'Personal / First name', 'current' => 'Report', 'requested' => 'Reporter', 'decision' => 'pending']]]);
    expect($request->fresh()->follow_up)->toBe('fixed')
        ->and(array_key_exists('Fix rejected profile changes', $employee->fresh()->onboardingSteps()))->toBeFalse();
});

test('a second reviewer can approve a rejected change, and the employee can keep a rejected correction', function () {
    extract(routingCompany());
    $make = fn () => ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'x', 'status' => 'pending',
        'changes' => [['key' => 'nickname', 'label' => 'Personal / Nickname', 'current' => 'R', 'requested' => 'Rep', 'decision' => 'pending']]]);
    $reject = function ($r) use ($hr) {
        test()->actingAs($hr);
        Livewire::test(ProfileChangeReview::class)->set('selected.'.$r->id, ['nickname'])->set('comment.'.$r->id, 'No')->call('decide', $r->id, 'rejected');
    };

    $a = $make();
    $reject($a);
    $a->update(['follow_up' => 'appealed', 'appeal_note' => 'Please look again', 'appealed_at' => now()]);
    test()->actingAs($super);
    Livewire::test(ProfileChangeReview::class)->call('overturn', $a->id);
    expect($a->fresh()->follow_up)->toBe('overturned')->and($a->fresh()->status)->toBe('approved')
        ->and($report->fresh()->profile->data['nickname'] ?? null)->toBe('Rep');

    $b = $make();
    $reject($b);
    test()->actingAs($hr);
    Livewire::test(RejectedChanges::class, ['employeeId' => $report->id])->call('keep', $b->id)->assertForbidden();
    test()->actingAs($reportUser);
    Livewire::test(RejectedChanges::class, ['employeeId' => $report->id])->call('keep', $b->id);
    expect($b->fresh()->follow_up)->toBe('kept');
});

test('the team includes everyone in the same position, even when the person also leads someone', function () {
    extract(routingCompany());
    $mk = fn (string $n) => Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-'.uniqid(), 'display_name' => $n, 'work_email' => uniqid().'@x.com',
        'department_id' => $dept->id, 'position_id' => $report->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active']);
    $a = $mk('Peer A');
    $mk('Peer B');
    $a->update(['reporting_manager_id' => $report->id]); // Report R now leads Peer A, and still has peer B
    expect(Access::circle($reportUser, 'team')->pluck('display_name')->sort()->values()->all())->toBe(['Head H', 'Manager M', 'Peer A', 'Peer B']);
});

test('a rejection made before the follow-up existed shows on the employee history and in tasks', function () {
    extract(routingCompany());
    ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'x', 'status' => 'partial', 'follow_up' => 'open',
        'decided_by' => $hr->id, 'decided_at' => now(), 'changes' => [['key' => 'nickname', 'label' => 'Personal / Nickname', 'current' => 'R', 'requested' => 'Rep', 'decision' => 'rejected', 'comment' => 'Wrong spelling']]]);
    test()->actingAs($reportUser);
    test()->get(route('employees.show', ['employee' => $report, 'tab' => 'history']))->assertOk()->assertSee('Rejected: action needed')->assertSee('Wrong spelling');
    test()->get(route('dashboard'))->assertOk()->assertSee('Fix rejected profile changes');
});

test('a notification only offers Open when the person may open the page', function () {
    extract(routingCompany());
    expect(NotificationLink::allows($reportUser, route('access-approvals')))->toBeFalse()
        ->and(NotificationLink::allows($reportUser, route('users')))->toBeFalse()
        ->and(NotificationLink::allows($reportUser, route('dashboard')))->toBeTrue()
        ->and(NotificationLink::allows($super, route('access-approvals')))->toBeTrue()
        ->and(NotificationLink::allows($reportUser, null))->toBeFalse();
    $n = $reportUser->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'access-control', 'data' => ['title' => 'Line Manager approved', 'body' => 'x', 'action_url' => route('users')]]);
    test()->actingAs($reportUser);
    test()->get(route('notifications'))->assertOk()->assertDontSee('notifications/'.$n->id.'/open')->assertSee('Mark as read');
    test()->get(route('notifications.open', $n->id))->assertRedirect(route('notifications'));
});

test('a line manager can only be chosen from the employee\'s own department', function () {
    extract(routingCompany());
    test()->actingAs($super);
    $finance = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Finance']);
    $outsider = Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-F', 'display_name' => 'Finance F', 'work_email' => 'ff@x.com',
        'department_id' => $finance->id, 'position_id' => $report->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active']);
    Livewire::test(ReportingLines::class)->call('edit', $report->id)->set('primaryId', $outsider->id)->set('reason', 'Move')->call('save')->assertHasErrors('primaryId');
    Livewire::test(ReportingLines::class)->call('edit', $report->id)->set('primaryId', $head->id)->set('secondaryId', $outsider->id)->set('reason', 'Dotted line is fine')->call('save')->assertHasNoErrors();
    Livewire::test(EmployeeForm::class)->set('departmentId', $dept->id)->assertViewHas('managers', fn ($m) => $m->pluck('id')->contains($manager->id) && ! $m->pluck('id')->contains($outsider->id))
        ->set('reportingManagerId', $manager->id)->set('departmentId', $finance->id)->assertSet('reportingManagerId', null);
});

test('files waiting in a pending change request are not deleted when another request is decided', function () {
    extract(routingCompany());
    Storage::fake('local');
    Storage::disk('local')->put('profile/waiting.pdf', 'x');
    ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'x', 'status' => 'pending',
        'changes' => [['key' => 'attachments', 'label' => 'Documents', 'current' => '', 'requested' => 'cv', 'decision' => 'pending', 'payload' => ['cv' => ['path' => 'profile/waiting.pdf', 'name' => 'cv.pdf']]]]]);
    $report->profileRecord()->pruneFiles(['profile/waiting.pdf']);
    expect(Storage::disk('local')->exists('profile/waiting.pdf'))->toBeTrue();
});

test('an HR admin gets no HR documents and their own profile goes to a Super Admin only', function () {
    extract(routingCompany());
    $second = User::factory()->create(['company_id' => $company->id, 'role_id' => $hr->role_id]); // another Admin
    $hrEmployee = Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_code' => 'E-HR', 'display_name' => 'Hr Self', 'work_email' => 'hrself@x.com',
        'department_id' => $dept->id, 'position_id' => $report->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $hr->id]);

    expect($hrEmployee->receivesHrDocuments())->toBeFalse()->and($report->receivesHrDocuments())->toBeTrue()
        ->and(array_key_exists('Accept HR documents', $hrEmployee->fresh()->onboardingSteps()))->toBeFalse()
        ->and(array_key_exists('Accept HR documents', $report->fresh()->onboardingSteps()))->toBeTrue();

    test()->actingAs($hr);
    test()->get(route('employees.show', ['employee' => $hrEmployee, 'tab' => 'hrdocs']))->assertOk()->assertDontSee('HR Documents (');
    test()->get(route('dashboard'))->assertOk()->assertDontSee('Documents waiting for you')->assertDontSee('My HR documents');

    // The assign screen will not take an HR admin as a recipient.
    Livewire::test(DocumentAssign::class)->call('addEmployee', $hrEmployee->id)->assertSet('employeeIds', []);

    // Their own profile change goes to the Super Admin, not to the other Admin.
    ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $hrEmployee->id, 'reason' => 'x', 'status' => 'pending', 'changes' => []]);
    $count = fn (User $u) => $u->notifications()->whereIn('type', ['profile-change-submitted', 'approval-assigned'])->count();
    expect($count($super))->toBe(1)->and($count($second))->toBe(0);
    test()->actingAs($second);
    expect(ProfileChangeReview::reviewable($second)->where('employee_id', $hrEmployee->id)->exists())->toBeFalse();
    expect(ProfileChangeReview::reviewable($super)->where('employee_id', $hrEmployee->id)->exists())->toBeTrue();
});

test('a stuck profile change is auto-rejected only when switched on and after twice the SLA limit', function () {
    extract(routingCompany());
    SlaPolicy::withoutGlobalScopes()->create(['company_id' => $company->id, 'workflow' => 'profile_changes', 'step' => 'Review', 'threshold_hours' => 24, 'escalate_to' => 'hod', 'is_active' => true]);
    $request = ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $report->id, 'reason' => 'Name fix', 'status' => 'pending',
        'changes' => [['key' => 'nickname', 'label' => 'Personal / Nickname', 'current' => 'R', 'requested' => 'Rep', 'decision' => 'pending']]]);
    $request->forceFill(['created_at' => now()->subDays(10)])->save();

    app(SlaEngine::class)->run();
    expect($request->fresh()->status)->toBe('pending');

    $company->update(['approval_settings' => ['auto_reject' => true, 'skip_weekends' => false]]);
    app(SlaEngine::class)->run();
    expect($request->fresh()->status)->toBe('rejected')->and($request->fresh()->follow_up)->toBe('open');
});

/** An employee asks, the system reads their Reporting Manager, and only that manager can decide. */
function pendingRequest(array $c)
{
    return ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'employee_id' => $c['report']->id, 'reason' => 'x', 'status' => 'pending',
        'changes' => [['key' => 'present_city', 'label' => 'City', 'current' => 'A', 'requested' => 'B', 'decision' => 'pending']]]);
}

test('a reporting manager rule routes the request to the requester\'s own manager', function () {
    $c = routingCompany();
    ApprovalRule::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'workflow' => 'profile_changes', 'approver_type' => 'reporting_manager']);
    $request = pendingRequest($c);

    $a = ApprovalAssignment::withoutGlobalScopes()->where('subject_id', $request->id)->first();
    expect($a->approver_id)->toBe($c['managerUser']->id)->and($a->resolved_as)->toBe('reporting_manager');

    // Someone else cannot approve it; the manager can.
    test()->actingAs($c['headUser']);
    Livewire::test(MyApprovals::class)->call('approve', $a->id)->assertForbidden();
    test()->actingAs($c['managerUser']);
    Livewire::test(MyApprovals::class)->assertSee('Report R')->call('approve', $a->id);
    expect($request->fresh()->status)->toBe('approved')->and($a->fresh()->status)->toBe('approved');
    Livewire::test(MyApprovals::class)->call('approve', $a->id)->assertForbidden();
});

test('no manager sends the request to the fallback, and nobody approves their own request', function () {
    $c = routingCompany();
    $c['report']->update(['reporting_manager_id' => null]);
    ApprovalRule::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'workflow' => 'profile_changes', 'approver_type' => 'reporting_manager',
        'fallback_type' => 'specific_employee', 'fallback_employee_id' => $c['head']->id]);
    $a = ApprovalAssignment::withoutGlobalScopes()->where('subject_id', pendingRequest($c)->id)->first();
    expect($a->approver_id)->toBe($c['headUser']->id)->and($a->used_fallback)->toBeTrue();

    // The requester is the department head: that type finds nobody else, so it falls to a Super Admin.
    ApprovalRule::withoutGlobalScopes()->where('workflow', 'profile_changes')->update(['approver_type' => 'department_head', 'fallback_type' => null]);
    $c['dept']->update(['head_id' => $c['report']->id]);
    $b = app(ApprovalRouting::class)->resolve($c['report']->fresh(), 'profile_changes');
    expect($b['approver']->id)->toBe($c['super']->id);
    test()->actingAs($c['reportUser']);
    expect(app(ApprovalRouting::class)->canDecide($c['reportUser'], $a))->toBeFalse();
});

test('changing the reporting manager moves a waiting request to the new manager and is audited', function () {
    $c = routingCompany();
    ApprovalRule::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'workflow' => 'profile_changes', 'approver_type' => 'reporting_manager']);
    $a = ApprovalAssignment::withoutGlobalScopes()->where('subject_id', pendingRequest($c)->id)->first();

    $c['report']->update(['reporting_manager_id' => $c['head']->id]);
    expect(app(ApprovalRouting::class)->reassignPending($c['report']->fresh()))->toBe(1);
    expect($a->fresh()->approver_id)->toBe($c['headUser']->id)->and($a->fresh()->history)->toHaveCount(1);
    expect(AuditLog::where('event', 'Approval reassigned')->exists())->toBeTrue();
});

test('a delegate covers an absent approver on My approvals', function () {
    $c = routingCompany();
    ApprovalRule::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'workflow' => 'profile_changes', 'approver_type' => 'reporting_manager']);
    $a = ApprovalAssignment::withoutGlobalScopes()->where('subject_id', pendingRequest($c)->id)->first();
    ApprovalDelegation::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'approver_id' => $c['managerUser']->id, 'delegate_id' => $c['headUser']->id,
        'starts_on' => today()->subDay(), 'ends_on' => today()->addDay(), 'scope' => 'all', 'is_active' => true]);
    test()->actingAs($c['headUser']);
    Livewire::test(MyApprovals::class)->assertSee('Report R')->call('approve', $a->id);
    expect($a->fresh()->status)->toBe('approved')->and($a->fresh()->decided_by)->toBe($c['headUser']->id);
});

test('a Super Admin decides role requests from My approvals, never their own', function () {
    $c = routingCompany();
    $second = User::factory()->create(['company_id' => $c['company']->id, 'role_id' => $c['super']->role_id]);
    $role = Role::withoutGlobalScopes()->where('company_id', $c['company']->id)->where('slug', 'line-manager')->first();
    $assignment = app(AccessApprovals::class)->request($c['super'], $c['reportUser'], $role, ['kind' => 'permanent', 'starts_on' => today()->toDateString(), 'ends_on' => null, 'scope' => null, 'reason' => 'Covers the team']);

    test()->actingAs($c['super']);
    Livewire::test(MyApprovals::class)->assertDontSee('Covers the team');
    test()->actingAs($second);
    Livewire::test(MyApprovals::class)->assertSee('Covers the team')
        ->call('decideRole', $assignment->id, false)->assertHasErrors('comment.r'.$assignment->id)
        ->call('decideRole', $assignment->id, true);
    expect($assignment->fresh()->status)->toBe('active');
});

test('an HR admin\'s own profile request reaches only a Super Admin in My approvals', function () {
    $c = routingCompany();
    $hrEmployee = Employee::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'employee_code' => 'E-HR', 'display_name' => 'Hr Person', 'work_email' => 'hrp@x.com',
        'department_id' => $c['dept']->id, 'position_id' => $c['report']->position_id, 'join_date' => '2025-01-01', 'work_country' => 'BD', 'office_city' => 'Dhaka',
        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $c['hr']->id]);
    $other = User::factory()->create(['company_id' => $c['company']->id, 'role_id' => $c['hr']->role_id]);
    $request = ProfileChangeRequest::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'employee_id' => $hrEmployee->id, 'reason' => 'x', 'status' => 'pending',
        'changes' => [['key' => 'present_city', 'label' => 'City', 'current' => 'A', 'requested' => 'B', 'decision' => 'pending']]]);
    $a = ApprovalAssignment::withoutGlobalScopes()->where('subject_id', $request->id)->first();
    expect($a->approver_id)->toBe($c['super']->id);
    $routing = app(ApprovalRouting::class);
    expect($routing->canDecide($other, $a))->toBeFalse()->and($routing->canDecide($c['hr'], $a))->toBeFalse()->and($routing->canDecide($c['super'], $a))->toBeTrue();
});
