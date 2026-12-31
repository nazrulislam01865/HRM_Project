<?php

use App\Livewire\ApprovalDelegations;
use App\Livewire\Leave;
use App\Livewire\MyApprovals;
use App\Models\ApprovalAssignment;
use App\Models\ApprovalDelegation;
use App\Models\BalanceAdjustment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveAssignmentRule;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePlan;
use App\Models\LeaveRequest;
use App\Models\LeaveRule;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Services\Leave\BalanceHistory;
use App\Services\Leave\Entitlements;
use App\Services\Leave\LeaveRequests;
use App\Services\Leave\Ledger;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Monday 2 Feb 2026. An employee under a line manager, an HR admin, a Super Admin and a 10-day casual plan. */
function leaveCompany(): array
{
    test()->travelTo('2026-02-02 09:00');
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);
    $role = fn (string $slug) => Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->first();
    $user = fn (string $slug) => User::factory()->create(['company_id' => $company->id, 'role_id' => $role($slug)->id]);
    [$super, $hr, $managerUser, $staffUser] = [$user('super-admin'), $user('admin'), $user('line-manager'), $user('employee')];
    $dept = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Engineering']);
    $pos = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => 'Engineer']);
    $emp = fn (?User $u, string $name, array $extra = []) => Employee::withoutGlobalScopes()->create($extra + [
        'company_id' => $company->id, 'employee_code' => 'E-'.uniqid(), 'display_name' => $name, 'work_email' => uniqid().'@x.com', 'department_id' => $dept->id, 'position_id' => $pos->id,
        'join_date' => '2024-01-01', 'work_country' => 'Bangladesh', 'office_city' => 'Dhaka', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $u?->id,
    ]);
    $manager = $emp($managerUser, 'Manager M');
    $staff = $emp($staffUser, 'Staff S', ['reporting_manager_id' => $manager->id]);
    $casual = LeaveType::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'CL', 'name' => 'Casual Leave']);
    $plan = LeavePlan::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Staff', 'effective_from' => '2026-01-01', 'status' => 'active']);
    LeaveRule::withoutGlobalScopes()->create(['company_id' => $company->id, 'leave_plan_id' => $plan->id, 'leave_type_id' => $casual->id, 'annual_days' => 10]);
    LeaveAssignmentRule::withoutGlobalScopes()->create(['company_id' => $company->id, 'leave_plan_id' => $plan->id, 'priority' => 0]);
    app(Entitlements::class)->run($company->id);

    return compact('company', 'super', 'hr', 'managerUser', 'staffUser', 'manager', 'staff', 'casual', 'plan');
}

function ask(array $c, string $from, ?string $to = null, ?Employee $who = null): LeaveRequest
{
    return app(LeaveRequests::class)->submit($who ?? $c['staff'], ['type' => $c['casual']->id, 'from' => $from, 'to' => $to ?? $from,
        'half' => false, 'reason' => 'Family', 'path' => null, 'file' => null]);
}

function bal(array $c): array
{
    return app(Ledger::class)->balance($c['staff']->id, $c['casual']->id, 2026);
}

test('grants post once, and are prorated for someone who joins during the year', function () {
    $c = leaveCompany();
    app(Entitlements::class)->run($c['company']->id);
    expect(bal($c)['allocated'])->toBe(10.0);

    $late = $c['staff']->replicate()->fill(['user_id' => null, 'employee_code' => 'E-NEW', 'work_email' => 'new@x.com', 'join_date' => '2026-07-01']);
    $late->save();
    app(Entitlements::class)->run(only: $late);
    expect(app(Ledger::class)->balance($late->id, $c['casual']->id, 2026)['allocated'])->toBe(5.0);
});

test('a request holds days, goes to the line manager and then HR, and the last approval uses them', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10', '2026-02-11');

    expect(bal($c))->toMatchArray(['used' => 0.0, 'pending' => 2.0, 'available' => 8.0])
        ->and(ApprovalAssignment::where('workflow', 'leave_requests')->first()->approver_id)->toBe($c['managerUser']->id);

    test()->actingAs($c['managerUser']);
    Livewire::test(MyApprovals::class)->assertSee('Casual Leave')->set('comment.a'.ApprovalAssignment::first()->id, 'Fine')->call('approve', ApprovalAssignment::first()->id);

    // The manager agreed; HR has the last word, and the days stay on hold until then.
    $second = ApprovalAssignment::latest('id')->first();
    expect($r->fresh()->status)->toBe('pending')->and($second->step)->toBe(2)->and($second->pool)->toBe('hr')
        ->and(bal($c))->toMatchArray(['used' => 0.0, 'pending' => 2.0])
        ->and(fn () => app(LeaveRequests::class)->decide($r->id, true, '', $c['managerUser']))->toThrow(HttpException::class);
    test()->actingAs($c['hr']);
    Livewire::test(MyApprovals::class)->set('comment.a'.$second->id, 'Fine')->call('approve', $second->id);

    expect($r->fresh()->status)->toBe('approved')
        ->and(bal($c))->toMatchArray(['used' => 2.0, 'pending' => 0.0, 'available' => 8.0]);
});

test('rejection and withdrawal release every held day, and cancellation returns used days', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $a = ask($c, '2026-02-10');
    app(LeaveRequests::class)->withdraw($a);
    $b = ask($c, '2026-02-11');
    app(LeaveRequests::class)->decide($b->id, false, 'Busy week', $c['managerUser']);
    expect(bal($c))->toMatchArray(['used' => 0.0, 'pending' => 0.0, 'available' => 10.0]);

    $d = ask($c, '2026-02-12');
    app(LeaveRequests::class)->decide($d->id, true, '', $c['managerUser']);
    app(LeaveRequests::class)->decide($d->id, true, '', $c['hr']);
    // Cancelling needs the manager only.
    app(LeaveRequests::class)->requestCancel($d->fresh());
    app(LeaveRequests::class)->decide($d->id, true, '', $c['managerUser']);
    expect($d->fresh()->status)->toBe('cancelled')->and(bal($c)['available'])->toBe(10.0);
});

test('weekends and published holidays are not charged, drafts are', function () {
    $c = leaveCompany();
    Holiday::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'date' => '2026-02-20', 'name' => 'Published', 'is_published' => true]);
    Holiday::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'date' => '2026-02-23', 'name' => 'Draft', 'is_published' => false]);

    // Fri 20 (holiday), weekend, Mon 23 (draft holiday).
    expect(app(LeaveRequests::class)->preview($c['staff'], $c['casual']->id, '2026-02-20', '2026-02-23', false)['days'])->toBe(1.0);
});

test('overlaps, too few days and nobody else deciding are refused', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $r = ask($c, '2026-02-10');

    expect(fn () => ask($c, '2026-02-10'))->toThrow(ValidationException::class)
        ->and(fn () => ask($c, '2026-03-02', '2026-03-31'))->toThrow(ValidationException::class)
        ->and(fn () => app(LeaveRequests::class)->decide($r->id, true, '', $c['staffUser']))->toThrow(HttpException::class);

    // HR is not the assigned approver.
    test()->actingAs($c['hr']);
    Livewire::test(Leave\TeamRequests::class)->set('note.'.$r->id, 'Fine')->call('decide', $r->id, true)->assertForbidden();
});

/** Approve a leave request at every level, as a Super Administrator in place of each approver. */
function grantLeave(LeaveRequest $request): void
{
    $super = User::superAdmins($request->company_id)->first();
    while ($request->fresh()->status === 'pending') {
        app(LeaveRequests::class)->decide($request->id, true, 'Fine', $super, true);
    }
}

test('without a manager the department head decides, and nobody approves their own leave', function () {
    $c = leaveCompany();
    [$headUser, $head] = person($c, 'department-manager');
    $c['staff']->department()->update(['head_id' => $head->id]);
    $c['staff']->update(['reporting_manager_id' => null]);
    test()->actingAs($c['staffUser']);
    ask($c, '2026-02-10');
    expect(ApprovalAssignment::first()->approver_id)->toBe($headUser->id)->and(ApprovalAssignment::first()->used_fallback)->toBeTrue();

    $hrEmployee = $c['staff']->replicate()->fill(['user_id' => $c['hr']->id, 'employee_code' => 'E-HR', 'work_email' => 'hr@x.com']);
    $hrEmployee->save();
    app(Entitlements::class)->run(only: $hrEmployee);
    test()->actingAs($c['hr']);
    $own = ask($c, '2026-02-11', who: $hrEmployee);
    app(LeaveRequests::class)->decide($own->id, true, 'Fine', $headUser);
    // The only HR Administrator is the one who asked, so level 2 is on hold.
    expect(ApprovalAssignment::latest('id')->first()->isBlocked())->toBeTrue()->and($own->fresh()->status)->toBe('pending');
});

test('a balance adjustment changes nothing until it is approved', function () {
    $c = leaveCompany();
    [$hr2] = person($c, 'admin');
    test()->actingAs($c['hr']);
    Livewire::test(Leave\Adjustments::class)
        ->set(['employeeId' => $c['staff']->id, 'typeId' => $c['casual']->id, 'days' => 1.5, 'reason' => 'Worked a holiday'])
        ->call('save')->assertHasNoErrors();
    expect(bal($c)['available'])->toBe(10.0);

    test()->actingAs($hr2);
    $id = ApprovalAssignment::first()->id;
    Livewire::test(MyApprovals::class)->set('comment.a'.$id, 'Fine')->call('approve', $id);
    expect(bal($c)['available'])->toBe(11.5)->and(BalanceAdjustment::first()->status)->toBe('approved');
});

test('two active assignment rules of one priority cannot be saved', function () {
    $c = leaveCompany();
    test()->actingAs($c['hr']);
    Livewire::test(Leave\AssignmentRules::class)->call('open')->set('form.leave_plan_id', $c['plan']->id)->call('save')->assertHasErrors('form.priority')
        ->set('form.priority', 5)->call('save')->assertHasNoErrors()
        ->set('testId', $c['staff']->id)->assertSee('gets:');
});

test('every leave page opens for the right roles only', function () {
    $c = leaveCompany();
    test()->actingAs($c['hr']);
    foreach (['', '/requests', '/calendar', '/balances', '/adjustments', '/types', '/holidays', '/schedules', '/plans', '/plan-rules', '/assignment'] as $page) {
        test()->get('/leave'.$page)->assertOk();
    }
    test()->get('/leave/balances?employee='.$c['staff']->id)->assertOk()->assertSee('Casual Leave');

    test()->actingAs($c['staffUser']);
    test()->get('/leave')->assertOk()->assertSee('Casual Leave');
    foreach (['/requests', '/balances', '/types', '/adjustments'] as $page) {
        test()->get('/leave'.$page)->assertForbidden();
    }
    Livewire::test(Leave\MyLeave::class)->call('apply')->set('typeId', $c['casual']->id)->set('from', '2026-02-10')->set('reason', 'Trip')
        ->call('submit')->assertHasNoErrors();
    expect(LeaveRequest::count())->toBe(1);
});

test('the setup forms save', function () {
    $c = leaveCompany();
    test()->actingAs($c['hr']);
    Livewire::test(Leave\Types::class)->call('open')->set('form.name', 'Sick Leave')->set('form.code', 'SL')->call('save')->assertHasNoErrors();
    Livewire::test(Leave\Holidays::class)->call('open')->set('form.name', 'Day')->set('form.date', '2026-03-26')->call('save')->assertHasNoErrors();
    Livewire::test(Leave\Schedules::class)->call('open')->set('form.name', 'General')->set('form.is_default', true)->call('save')->assertHasNoErrors();
    Livewire::test(Leave\Plans::class)->call('open')->set('form.name', 'Intern')->call('save')->assertHasNoErrors();
    Livewire::test(Leave\PlanRules::class)->call('open')->set('form.leave_plan_id', $c['plan']->id)
        ->set('form.leave_type_id', LeaveType::where('code', 'SL')->value('id'))->set('form.annual_days', 14)->call('save')->assertHasNoErrors();
    expect(bal($c)['allocated'])->toBe(10.0);
});

test('a delegation that follows leave covers exactly the days of approved leave', function () {
    $c = leaveCompany();
    $cover = User::factory()->create(['company_id' => $c['company']->id, 'role_id' => $c['hr']->role_id]);
    test()->actingAs($c['super']);
    Livewire::test(ApprovalDelegations::class)->call('open')->set('approverId', $c['managerUser']->id)->set('delegateId', $cover->id)->set('syncLeave', true)->set('reason', 'Covers every leave')->call('save')->assertHasNoErrors();
    $rule = ApprovalDelegation::sole();
    expect($rule->ends_on)->toBeNull()->and($rule->state())->toBe('standby');

    test()->actingAs($c['managerUser']);
    $away = ask($c, '2026-02-10', '2026-02-11', $c['manager']);
    test()->actingAs($c['super']);
    grantLeave($away);
    expect($rule->state())->toBe('scheduled')->and(ApprovalDelegation::current()->count())->toBe(0)
        ->and($cover->notifications()->get()->pluck('data.title'))->toContain('You are covering for '.$c['managerUser']->name)
        ->and($c['managerUser']->notifications()->get()->pluck('data.title'))->not->toContain('Arrange cover for your approvals');
    test()->get(route('delegations'))->assertOk()->assertSee('whenever they are on approved leave');

    test()->actingAs($c['staffUser']);
    ask($c, '2026-02-20');
    $waiting = ApprovalAssignment::where('status', 'pending')->sole();
    $may = fn () => app(ApprovalRouting::class)->canDecide($cover->fresh(), $waiting->fresh());
    expect($may())->toBeFalse();
    test()->travelTo('2026-02-11 09:00');
    User::$accessVersion++;
    expect($rule->state())->toBe('active')->and($may())->toBeTrue();
    test()->travelTo('2026-02-12 09:00');
    User::$accessVersion++;
    expect($may())->toBeFalse()->and($rule->state())->toBe('standby');
});

test('HR exports leave requests and balances, a line manager cannot', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    ask($c, '2026-02-10');
    test()->actingAs($c['hr']);
    $csv = base64_decode(Livewire::test(Leave\TeamRequests::class)->call('export')->assertFileDownloaded()->effects['download']['content']);
    expect($csv)->toContain('Staff S')->toContain('Casual Leave')->not->toContain('Family');
    Livewire::test(Leave\Balances::class)->call('export')->assertFileDownloaded();

    test()->actingAs($c['managerUser']);
    Livewire::test(Leave\TeamRequests::class)->call('export')->assertForbidden();
});

test('balance history tells each request as one story, with the days returned after a cancellation', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $request = ask($c, '2026-02-10');
    app(LeaveRequests::class)->decide($request->id, true, '', $c['managerUser']);
    app(LeaveRequests::class)->decide($request->id, true, '', $c['hr']);
    app(LeaveRequests::class)->requestCancel($request->fresh());
    app(LeaveRequests::class)->decide($request->id, true, '', $c['managerUser']);

    $items = app(BalanceHistory::class)->items(LeaveLedgerEntry::with('type')->where('employee_id', $c['staff']->id)->get());

    expect($items)->toHaveCount(2)
        ->and($items[0]['change'])->toBe(0.0)->and($items[0]['after'])->toBe(10.0)
        ->and(array_column($items[0]['steps'], 'label'))->toBe(['Requested', 'Approved', 'Cancellation approved, days returned'])
        ->and($items[1]['title'])->toBe('Yearly allowance')->and($items[1]['change'])->toBe(10.0);

    test()->actingAs($c['hr']);
    Livewire::test(Leave\Balances::class)->set('employee', $c['staff']->id)->assertSee('Cancellation approved, days returned')->assertSee('days left');
});

test('the form cannot be submitted for dates that would be refused, such as a Sunday', function () {
    $c = leaveCompany();
    test()->actingAs($c['staffUser']);
    $blocked = 'class="btn-primary" disabled';

    Livewire::test(Leave\MyLeave::class)->call('apply')->set('typeId', $c['casual']->id)->set('from', '2026-02-08')
        ->assertSee('These dates are all weekends or holidays.')->assertSeeHtml($blocked)
        ->set('from', '2026-02-10')->set('to', '2026-02-10')->assertDontSeeHtml($blocked);
});
