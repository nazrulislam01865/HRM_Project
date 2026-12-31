<?php

use App\Livewire\Attendance;
use App\Models\ApprovalAssignment;
use App\Models\AttendanceAssignmentRule;
use App\Models\AttendanceClosing;
use App\Models\AttendanceDay;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceUser;
use App\Models\AttendanceEvent;
use App\Models\AttendanceImport;
use App\Models\AttendanceLocation;
use App\Models\AttendanceViolation;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Attendance\Closing;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\Penalties;
use App\Services\Attendance\Periods;
use App\Services\Attendance\Punches;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Two late days propose one day of casual leave; every absent day is an unpaid day. */
function penaltyCompany(array $policy = []): array
{
    $c = attendanceCompany();
    $c['policy']->update($policy + ['late_action' => 'leave', 'late_threshold' => 2, 'late_trigger' => 'every', 'late_days' => 1, 'late_leave_type_id' => $c['casual']->id, 'absence_action' => 'payroll']);
    $c['month'] = Carbon::parse('2026-02-01');

    return $c;
}

/** @param array<int, string> $days */
function lateOn(Employee $who, array $days): void
{
    foreach ($days as $day) {
        punchDay($who, "2026-02-$day", ['in' => '09:30', 'out' => '19:00']);
    }
}

function proposal(array $c, string $rule, ?Employee $who = null): ?AttendanceViolation
{
    return AttendanceViolation::withoutGlobalScopes()->where(['employee_id' => ($who ?? $c['staff'])->id, 'rule' => $rule, 'status' => 'pending'])->first();
}

function post(array $c, AttendanceViolation $v, array $as = []): void
{
    app(Penalties::class)->decide($v->id, true, 'Checked', $c['hr'], $as + ['action' => $v->action, 'days' => $v->days, 'leave_type_id' => $v->leave_type_id]);
}

/** Decide everything that waits, so that the month can close. */
function settleMonth(array $c): void
{
    app(Penalties::class)->evaluate($c['company']->id, $c['month']);
    AttendanceViolation::withoutGlobalScopes()->where('status', 'pending')->update(['status' => 'rejected']);
}

/** @param array<int, string> $lines */
function terminalFile(array $c, array $lines, array $ids = ['101' => 'staff'], string $zone = 'Asia/Dhaka'): AttendanceImport
{
    $device = AttendanceDevice::withoutGlobalScopes()->firstOrCreate(['company_id' => $c['company']->id, 'name' => 'Gate'], ['timezone' => $zone]);
    foreach ($ids as $id => $who) {
        AttendanceDeviceUser::withoutGlobalScopes()->firstOrCreate(['company_id' => $c['company']->id, 'attendance_device_id' => $device->id, 'terminal_id' => (string) $id], ['employee_id' => $c[$who]->id]);
    }
    test()->actingAs($c['hr']);
    Storage::fake('local');
    Livewire::test(Attendance\ImportPunches::class)->set('deviceId', (string) $device->id)
        ->set('file', UploadedFile::fake()->createWithContent('punches.csv', "terminal_id,time,type\n".implode("\n", $lines)))->call('readFile')->assertHasNoErrors();

    return AttendanceImport::latest('id')->first();
}

test('late days propose a penalty each time the number is reached, and running the rules again proposes nothing twice', function () {
    $c = penaltyCompany(['absence_action' => 'none']);
    lateOn($c['staff'], ['03']);
    $run = fn () => app(Penalties::class)->evaluate($c['company']->id, $c['month']);
    expect($run())->toBe(0);
    lateOn($c['staff'], ['04', '05']);
    $run();
    $run();
    $first = proposal($c, 'late');
    expect(AttendanceViolation::withoutGlobalScopes()->count())->toBe(1)->and($first->dates)->toBe(['2026-02-03', '2026-02-04'])->and($first->days)->toBe(1.0)
        ->and(bal($c)['available'])->toBe(10.0);

    post($c, $first);
    expect(bal($c)['available'])->toBe(9.0)->and($run())->toBe(0);
    // The third late day was not used yet, so one more is enough for the next proposal.
    lateOn($c['staff'], ['06']);
    $run();
    expect(proposal($c, 'late')->dates)->toBe(['2026-02-05', '2026-02-06']);
});

test('the late rule counts as the policy says', function (array $policy, int $late, int $times) {
    $c = penaltyCompany($policy + ['late_threshold' => 5]);
    expect(Penalties::times($c['policy'], $late))->toBe($times);
})->with([
    'below the number' => [['late_trigger' => 'every'], 4, 0], 'at the number' => [['late_trigger' => 'every'], 5, 1], 'twice the number' => [['late_trigger' => 'every'], 10, 2],
    'once a month' => [['late_trigger' => 'once'], 10, 1], 'no rule' => [['late_action' => 'none'], 10, 0],
]);

test('an absence proposal shrinks when a day is corrected, and a stale one cannot be posted', function () {
    $c = penaltyCompany();
    closeDays('2026-02-05 09:00');
    app(Penalties::class)->evaluate($c['company']->id, $c['month']);
    $seen = proposal($c, 'absent');
    expect($seen->days)->toBe(3.0)->and($seen->action)->toBe('payroll');

    test()->actingAs($c['staffUser']);
    $correction = app(Corrections::class)->submit($c['staff'], ['date' => '2026-02-03', 'type' => 'official_duty', 'in' => '09:00', 'out' => '18:00', 'reason' => 'Client']);
    app(Corrections::class)->decide($correction->id, true, '', $c['managerUser']);
    app(Corrections::class)->decide($correction->id, true, '', $c['hr']);
    expect(fn () => post($c, $seen))->toThrow(ValidationException::class)->and($seen->fresh()->status)->toBe('pending')->and($seen->fresh()->days)->toBe(2.0);
    post($c, $seen->fresh());
    expect($seen->fresh()->status)->toBe('approved');
});

test('HR may make a penalty milder but not harsher, not beyond the balance and never their own', function () {
    $c = penaltyCompany();
    closeDays('2026-02-05 09:00');
    app(Penalties::class)->evaluate($c['company']->id, $c['month']);
    $v = proposal($c, 'absent');
    expect(fn () => post($c, $v, ['days' => 4.0]))->toThrow(ValidationException::class)
        ->and(fn () => app(Penalties::class)->decide($v->id, true, 'x', $c['staffUser'], ['action' => 'warning', 'days' => 0, 'leave_type_id' => null]))->toThrow(HttpException::class);
    $empty = LeaveType::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'code' => 'EL', 'name' => 'Earned']);
    expect(fn () => post($c, $v, ['action' => 'leave', 'leave_type_id' => $empty->id]))->toThrow(ValidationException::class);
    post($c, $v, ['action' => 'leave', 'days' => 0.5, 'leave_type_id' => $c['casual']->id]);
    expect(bal($c)['available'])->toBe(9.5);

    app(Penalties::class)->reverse($v->id, 'Mistake', $c['hr']);
    expect(bal($c)['available'])->toBe(10.0)->and($v->fresh()->status)->toBe('reversed')
        ->and(fn () => app(Penalties::class)->reverse($v->id, 'Again', $c['hr']))->toThrow(HttpException::class);
});

test('a month closes only when it is over and nothing is waiting, and a refused closing keeps the new proposals', function () {
    $c = penaltyCompany();
    $lock = fn () => app(Closing::class)->lock($c['company']->id, $c['month'], 'Done', $c['hr']);
    test()->actingAs($c['staffUser']);
    $leave = ask($c, '2026-02-10');
    expect($lock)->toThrow(ValidationException::class, 'not over');
    test()->travelTo('2026-03-03 09:00');
    expect($lock)->toThrow(ValidationException::class, 'still waiting')->and(proposal($c, 'absent'))->not->toBeNull();
    settleMonth($c);
    expect($lock)->toThrow(ValidationException::class, '1 item(s)');
    LeaveRequest::withoutGlobalScopes()->whereKey($leave->id)->update(['status' => 'withdrawn']);
    settleMonth($c);
    $lock();
    expect(app(Periods::class)->closed($c['company']->id))->toBe(['2026-02']);
});

test('a closed month takes no changes until it is reopened', function () {
    $c = penaltyCompany(['late_action' => 'none', 'absence_action' => 'none']);
    $c['plan']->rules()->update(['allow_backdated' => true]);
    punchDay($c['staff'], '2026-02-03', ['in' => '09:30', 'out' => '18:00']);
    test()->travelTo('2026-03-03 09:00');
    app(Closing::class)->lock($c['company']->id, $c['month'], 'Done', $c['hr']);
    $correct = fn () => app(Corrections::class)->submit($c['staff'], ['date' => '2026-02-03', 'type' => 'other', 'in' => '09:00', 'out' => '18:00', 'reason' => 'x']);
    test()->actingAs($c['staffUser']);
    expect($correct)->toThrow(ValidationException::class, 'closed')
        ->and(fn () => ask($c, '2026-02-27', '2026-03-02'))->toThrow(ValidationException::class, 'closed')
        ->and(fn () => app(Penalties::class)->evaluate($c['company']->id, $c['month']))->toThrow(ValidationException::class, 'closed');
    AttendanceDay::withoutGlobalScopes()->where('employee_id', $c['staff']->id)->whereDate('work_date', '2026-02-03')->update(['note' => 'kept']);
    app(DayBuilder::class)->rebuild(collect([$c['staff']]), '2026-02-01', '2026-03-02');
    expect(AttendanceDay::withoutGlobalScopes()->where('note', 'kept')->count())->toBe(1);
    $import = terminalFile($c, ['101,2026-02-04 09:00,', '101,2026-03-02 09:00,']);
    Livewire::test(Attendance\ImportPunches::class)->call('select', $import->id)->assertSee('This month is closed')->call('confirm', $import->id);
    expect($import->fresh()->only('added', 'refused'))->toBe(['added' => 1, 'refused' => 1]);

    Livewire::test(Attendance\MonthlyClosing::class)->set('month', '2026-02')->call('reopen')->assertHasErrors('note')->set('note', 'Wrong day')->call('reopen')->assertHasNoErrors();
    test()->actingAs($c['staffUser']);
    expect($correct()->status)->toBe('pending');
});

test('payroll gets the approved days of a closed month, with unpaid leave split at the end of the month', function () {
    $c = penaltyCompany(['late_action' => 'none']);
    $unpaid = LeaveType::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'code' => 'LWP', 'name' => 'Unpaid', 'payment' => 'unpaid']);
    LeaveRequest::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'employee_id' => $c['staff']->id, 'leave_type_id' => $unpaid->id, 'leave_plan_id' => $c['plan']->id, 'start_date' => '2026-02-26', 'end_date' => '2026-03-02',
        'days' => 3, 'charged_dates' => ['2026-02-26', '2026-02-27', '2026-03-02'], 'reason' => 'x', 'status' => 'approved', 'waiting_since' => now()]);
    closeDays('2026-02-03 20:00');
    test()->travelTo('2026-03-03 09:00');
    app(Penalties::class)->evaluate($c['company']->id, $c['month']);
    $v = proposal($c, 'absent');
    post($c, $v, ['days' => 2.0]);
    test()->actingAs($c['hr']);
    Livewire::test(Attendance\Payroll::class)->set('month', '2026-02')->call('export')->assertStatus(409);
    settleMonth($c);
    app(Closing::class)->lock($c['company']->id, $c['month'], 'Done', $c['hr']);

    expect(app(Closing::class)->payroll($c['company']->id, $c['month'])->map(fn ($r) => [$r['days'], $r['type'], $r['reference']])->all())
        ->toEqual([[2.0, 'Absence', $v->reference()], [2.0, 'Unpaid leave', 'LR-'.LeaveRequest::withoutGlobalScopes()->value('id')]]);
    Livewire::test(Attendance\Payroll::class)->set('month', '2026-02')->call('export')->assertStatus(409);      // not approved yet
    withoutApproval($c['company'], 'payroll');
    Livewire::test(Attendance\Payroll::class)->set('month', '2026-02')->call('export')->assertFileDownloaded('payroll-2026-02-20260303.csv');
    expect(app(Closing::class)->isExported($c['company']->id, $c['month']))->toBeTrue()->and(AttendanceClosing::pluck('action')->all())->toBe(['lock', 'export']);
    app(Closing::class)->reopen($c['company']->id, $c['month'], 'Again', $c['hr']);
    expect(app(Closing::class)->isExported($c['company']->id, $c['month']))->toBeFalse();
});

test('a terminal file gives arrival and departure, and the same file again adds nothing', function () {
    $c = attendanceCompany();
    test()->travelTo('2026-02-06 09:00');
    $lines = ['101,2026-02-03 09:00,', '101,2026-02-03 09:02,', '101,2026-02-03 13:05,', '101,2026-02-03 18:00:30,', '101,2026-02-04 09:20,', '999,2026-02-03 09:00,', '101,03/02/2026 09:00,', '101,2027-01-01 09:00,'];
    $import = terminalFile($c, $lines);
    Livewire::test(Attendance\ImportPunches::class)->call('select', $import->id)->assertSee('not linked to an employee')->call('confirm', $import->id);
    expect($import->fresh()->only('added', 'duplicates', 'refused', 'rows'))->toBe(['added' => 5, 'duplicates' => 0, 'refused' => 3, 'rows' => null]);

    $day = AttendanceDay::where('employee_id', $c['staff']->id)->whereDate('work_date', '2026-02-03')->sole();
    expect($day->status)->toBe('present')->and($day->clock('check_out'))->toBe('18:00')->and($day->break_minutes)->toBe(60)->and($day->net_minutes)->toBe(480)
        ->and(dayStatus($c['staff'], '2026-02-04'))->toBe('missing_checkout');

    $again = terminalFile($c, $lines);
    Livewire::test(Attendance\ImportPunches::class)->call('confirm', $again->id);
    expect($again->fresh()->only('added', 'duplicates'))->toBe(['added' => 0, 'duplicates' => 5])->and(AttendanceEvent::count())->toBe(5);
});

test('terminal times are read on the clock of the terminal, and unknown numbers can be linked while importing', function () {
    $c = attendanceCompany();
    test()->travelTo('2026-02-06 09:00');
    $import = terminalFile($c, ['7,2026-02-03 03:00,in'], [], 'UTC');
    Livewire::test(Attendance\ImportPunches::class)->call('select', $import->id)->set('link.'.bin2hex('7'), (string) $c['staff']->id)->call('linkIds')->call('confirm', $import->id);
    expect(AttendanceDay::where('employee_id', $c['staff']->id)->whereDate('work_date', '2026-02-03')->sole()->clock('check_in'))->toBe('09:00');
});

test('the location decides where office check-ins are accepted', function (string $method, string $networks, bool $allowed) {
    $c = attendanceCompany();
    $location = AttendanceLocation::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'name' => 'HQ', 'method' => $method, 'networks' => $networks]);
    AttendanceAssignmentRule::withoutGlobalScopes()->update(['attendance_location_id' => $location->id]);
    test()->actingAs($c['staffUser']);
    $page = Livewire::test(Attendance\Today::class)->call('punch', 'in');
    $allowed ? $page->assertHasNoErrors() : $page->assertHasErrors('punch');
    expect(AttendanceEvent::count())->toBe((int) $allowed);

    // A home day is not tied to the office.
    $c['staff']->update(['work_arrangement' => 'Remote']);
    AttendanceDay::query()->delete();
    AttendanceEvent::query()->delete();
    expect(app(Punches::class)->punch($c['staff']->fresh(), 'in', 'remote')->mode)->toBe('remote');
})->with(['this network' => ['network', '10.0.0.0/8, 127.0.0.1', true], 'another network' => ['network', '192.0.2.0/24', false], 'terminal only' => ['device', '', false], 'anywhere' => ['web', '', true]]);

test('month-end pages follow the role', function () {
    $c = penaltyCompany();
    closeDays('2026-02-05 09:00');
    app(Penalties::class)->evaluate($c['company']->id, $c['month']);
    $hrOnly = ['/violations', '/closing', '/payroll', '/import', '/locations', '/terminals', '/terminal-ids'];
    test()->actingAs($c['hr']);
    foreach ([...$hrOnly, '/reports', '/reports?type=balances', '/reports?type=utilization', '/reports?type=violations', '/policies', '/dashboard'] as $page) {
        test()->get('/attendance'.$page)->assertOk();
    }
    test()->get('/attendance/violations?month=2026-02')->assertSee('Staff S');
    Livewire::test(Attendance\Violations::class)->set('month', '2026-02')->call('review', proposal($c, 'absent')->id)->call('decide', proposal($c, 'absent')->id, true)->assertHasErrors('note')
        ->set('note', 'Fine')->call('decide', proposal($c, 'absent')->id, true)->assertHasNoErrors();
    expect(proposal($c, 'absent')->status)->toBe('pending')->and(ApprovalAssignment::where('process', 'deduction')->count())->toBe(1);   // posted after its approval
    post($c, proposal($c, 'absent'));

    test()->actingAs($c['managerUser']);
    foreach ($hrOnly as $page) {
        test()->get('/attendance'.$page)->assertForbidden();
    }
    test()->get('/attendance/reports')->assertForbidden();
    allow($c['managerUser']->role, ['leave_attendance_reports.view' => 'direct']);
    test()->actingAs($c['managerUser']->fresh());
    test()->get('/attendance/reports?month=2026-02')->assertOk()->assertSee('Staff S');
    Livewire::test(Attendance\Reports::class)->call('export')->assertForbidden();

    test()->actingAs($c['staffUser']);
    foreach ([...$hrOnly, '/reports'] as $page) {
        test()->get('/attendance'.$page)->assertForbidden();
    }
    test()->get('/attendance/history?month=2026-02')->assertSee('Penalties this month');
});

test('setup refuses a late rule without its details, a wrong network and switching off a location in use', function () {
    $c = attendanceCompany();
    test()->actingAs($c['hr']);
    Livewire::test(Attendance\Policies::class)->call('open', $c['policy']->id)->set('form.late_action', 'leave')->call('save')->assertHasErrors(['form.late_threshold', 'form.late_days', 'form.late_leave_type_id'])
        ->set('form.late_threshold', 5)->set('form.late_days', 1)->set('form.late_leave_type_id', $c['casual']->id)->call('save')->assertHasNoErrors()
        ->call('test', $c['policy']->id)->set('tryIn', '09:11')->set('tryLate', 10)->assertSee('10 late days in a month: 2 days of Casual Leave will be proposed for deduction.')->assertSee('Late');
    $page = Livewire::test(Attendance\Locations::class)->call('open')->set('form.name', 'HQ')->set('form.method', 'network')->call('save')->assertHasErrors('form.networks')
        ->set('form.networks', '10.0.0.0/99')->call('save')->assertHasErrors('form.networks')->set('form.networks', '10.0.0.0/8')->call('save')->assertHasNoErrors();
    $id = AttendanceLocation::value('id');
    AttendanceAssignmentRule::query()->update(['attendance_location_id' => $id]);
    $page->call('open', $id)->set('form.is_active', false)->call('save')->assertHasErrors('form.is_active');
});
