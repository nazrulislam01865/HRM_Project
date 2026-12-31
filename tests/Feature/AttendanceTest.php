<?php

use App\Livewire\Attendance;
use App\Livewire\MyApprovals;
use App\Models\ApprovalAssignment;
use App\Models\AttendanceAssignmentRule;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendanceEvent;
use App\Models\AttendancePolicy;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WfhRequest;
use App\Models\WorkSchedule;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\Punches;
use App\Services\Attendance\WfhRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** The leave company with a 09:00 to 18:00 Dhaka shift and a 10-minute policy for everyone from 2 Feb 2026, a Monday. */
function attendanceCompany(): array
{
    $c = leaveCompany();
    $id = ['company_id' => $c['company']->id];
    $c['shift'] = WorkSchedule::withoutGlobalScopes()->create($id + ['name' => 'General', 'days' => [1, 2, 3, 4, 5], 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'grace_minutes' => 10, 'timezone' => 'Asia/Dhaka', 'is_default' => true]);
    $c['policy'] = AttendancePolicy::withoutGlobalScopes()->create($id + ['name' => 'Standard', 'effective_from' => '2026-02-02', 'required_minutes' => 480, 'half_day_minutes' => 240, 'status' => 'active']);
    AttendanceAssignmentRule::withoutGlobalScopes()->create($id + ['attendance_policy_id' => $c['policy']->id, 'work_schedule_id' => $c['shift']->id, 'priority' => 0, 'effective_from' => '2026-02-02', 'is_active' => true]);

    return $c;
}

/** Punch at Dhaka times, for example punchDay($staff, '2026-02-03', ['in' => '09:00', 'out' => '18:00']). */
function punchDay(Employee $who, string $date, array $punches): AttendanceDay
{
    foreach ($punches as $kind => $time) {
        test()->travelTo(now()->parse("$date $time", 'Asia/Dhaka')->utc());
        app(Punches::class)->punch($who, $kind, 'office');
    }

    return AttendanceDay::withoutGlobalScopes()->where('employee_id', $who->id)->whereDate('work_date', $date)->sole();
}

function closeDays(string $utc): void
{
    test()->travelTo($utc);
    test()->artisan('attendance:close')->assertSuccessful();
}

function dayStatus(Employee $who, string $date): ?string
{
    return AttendanceDay::withoutGlobalScopes()->where('employee_id', $who->id)->whereDate('work_date', $date)->value('status');
}

test('grace is allowed up to its last minute', function (string $in, string $out, string $status) {
    $c = attendanceCompany();
    $c['policy']->update(['required_minutes' => 0, 'half_day_minutes' => 0]);
    expect(punchDay($c['staff'], '2026-02-03', ['in' => $in, 'out' => $out])->status)->toBe($status);
})->with([
    'in at the last minute of grace' => ['09:10', '18:00', 'present'],
    'in one minute after grace' => ['09:11', '18:00', 'late'],
    'out at the first minute of grace' => ['09:00', '17:50', 'present'],
    'out one minute before grace' => ['09:00', '17:49', 'early_exit'],
]);

test('net time leaves breaks out, and a short day is insufficient', function () {
    $c = attendanceCompany();
    $day = punchDay($c['staff'], '2026-02-03', ['in' => '09:00', 'break' => '13:00', 'resume' => '14:30', 'out' => '18:00']);
    expect($day->break_minutes)->toBe(90)->and($day->net_minutes)->toBe(450)->and($day->status)->toBe('insufficient')->and($day->clock('check_in'))->toBe('09:00');
});

test('a punch out of order is refused and stored punches cannot change', function () {
    $c = attendanceCompany();
    expect(fn () => app(Punches::class)->punch($c['staff'], 'out', 'office'))->toThrow(ValidationException::class);
    app(Punches::class)->punch($c['staff'], 'in', 'office');
    expect(fn () => app(Punches::class)->punch($c['staff'], 'in', 'office'))->toThrow(ValidationException::class)
        ->and(AttendanceEvent::withoutGlobalScopes()->count())->toBe(1)
        ->and(fn () => AttendanceEvent::withoutGlobalScopes()->first()->update(['kind' => 'out']))->toThrow(LogicException::class);
});

test('closing marks absence, missing check-out, holidays, weekends and leave', function () {
    $c = attendanceCompany();
    Holiday::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'name' => 'Day', 'date' => '2026-02-05', 'is_published' => true]);
    test()->actingAs($c['staffUser']);
    $leave = ask($c, '2026-02-06');
    grantLeave($leave);
    punchDay($c['staff'], '2026-02-03', ['in' => '09:00']);
    closeDays('2026-02-08 20:00');

    expect(collect(['02', '03', '04', '05', '06', '07'])->map(fn ($d) => dayStatus($c['staff'], "2026-02-$d"))->all())
        ->toBe(['absent', 'missing_checkout', 'absent', 'holiday', 'on_leave', 'weekly_off']);

    // A day counted as absent becomes leave when the leave is approved afterwards.
    $late = ask($c, '2026-02-09');
    closeDays('2026-02-10 09:00');
    expect(dayStatus($c['staff'], '2026-02-09'))->toBe('absent');
    grantLeave($late);
    expect(dayStatus($c['staff'], '2026-02-09'))->toBe('on_leave');
});

test('nobody is marked absent without a policy, and a closed day keeps the rules it was counted under', function () {
    $c = attendanceCompany();
    punchDay($c['staff'], '2026-02-03', ['in' => '09:08', 'out' => '18:10']);
    $c['policy']->update(['late_grace_minutes' => 0]);
    test()->travelTo('2026-02-04 09:00');
    app(DayBuilder::class)->rebuild(collect([$c['staff']]), '2026-02-03', '2026-02-03');
    expect(dayStatus($c['staff'], '2026-02-03'))->toBe('present');

    $c['policy']->update(['status' => 'inactive']);
    closeDays('2026-02-06 09:00');
    expect(dayStatus($c['staff'], '2026-02-05'))->toBeNull();
});

test('a correction goes to the line manager, and approval counts the day again without touching the punches', function () {
    $c = attendanceCompany();
    punchDay($c['staff'], '2026-02-03', ['in' => '09:30']);
    closeDays('2026-02-04 09:00');
    test()->actingAs($c['staffUser']);
    Livewire::test(Attendance\History::class)->call('correct', '2026-02-03')->assertSet('in', '09:30')->set('type', 'missing_out')->set('in', '09:00')->set('out', '18:00')->set('reason', 'Forgot')
        ->call('submit')->assertHasNoErrors();
    $correction = AttendanceCorrection::sole();
    $assignment = ApprovalAssignment::where('workflow', 'attendance_corrections')->sole();
    expect($assignment->approver_id)->toBe($c['managerUser']->id)
        ->and(fn () => app(Corrections::class)->submit($c['staff'], ['date' => '2026-02-03', 'type' => 'other', 'in' => '09:00', 'out' => '17:00', 'reason' => 'Again']))->toThrow(ValidationException::class)
        ->and(fn () => app(Corrections::class)->decide($correction->id, true, '', $c['staffUser']))->toThrow(HttpException::class);

    test()->actingAs($c['managerUser']);
    test()->get(route('attendance.corrections'))->assertOk()->assertSee('09:30 to no check-out')->assertSee('09:00 to 18:00');
    Livewire::test(Attendance\CorrectionQueue::class)->call('decide', $correction->id, false)->assertHasErrors("note.{$correction->id}");
    Livewire::test(MyApprovals::class)->assertSee('Missing check-out')->set('comment.a'.$assignment->id, 'Fine')->call('approve', $assignment->id);
    app(Corrections::class)->decide($correction->id, true, 'Fine', $c['hr']);

    $day = AttendanceDay::whereDate('work_date', '2026-02-03')->where('employee_id', $c['staff']->id)->sole();
    expect($day->status)->toBe('regularized')->and($day->net_minutes)->toBe(480)
        ->and(AttendanceEvent::sole()->at->setTimezone('Asia/Dhaka')->format('H:i'))->toBe('09:30');
});

test('a correction must be in the past and end after it starts', function (string $date, string $in, string $out) {
    $c = attendanceCompany();
    expect(fn () => app(Corrections::class)->submit($c['staff'], ['date' => $date, 'type' => 'other', 'in' => $in, 'out' => $out, 'reason' => 'x']))->toThrow(ValidationException::class);
})->with([['2026-02-03', '09:00', '18:00'], ['2026-02-02', '14:00', '13:00'], ['2023-12-01', '09:00', '18:00']]);

test('home is only offered on days approved for it', function () {
    $c = attendanceCompany();
    test()->actingAs($c['staffUser']);
    Livewire::test(Attendance\WorkFromHome::class)->call('ask')->set('from', '2026-02-03')->set('reason', 'Plumber')->call('submit')->assertHasNoErrors();
    $request = WfhRequest::sole();
    expect($request->days)->toBe(1)
        ->and(fn () => app(WfhRequests::class)->submit($c['staff'], ['from' => '2026-02-03', 'to' => '2026-02-04', 'reason' => 'x']))->toThrow(ValidationException::class);
    test()->travelTo('2026-02-03 03:00');
    expect(fn () => app(Punches::class)->punch($c['staff'], 'in', 'remote'))->toThrow(ValidationException::class);

    test()->actingAs($c['managerUser']);
    Livewire::test(Attendance\WfhQueue::class)->call('decide', $request->id, true)->assertHasErrors("note.{$request->id}")->set("note.{$request->id}", 'Fine')->call('decide', $request->id, true);
    test()->actingAs($c['staffUser']);
    Livewire::test(Attendance\Today::class)->assertSet('mode', 'remote')->call('punch', 'in')->assertHasNoErrors();
    expect($request->fresh()->status)->toBe('approved')->and(AttendanceDay::sole()->mode)->toBe('remote');
});

test('attendance pages follow the role and its reach', function () {
    $c = attendanceCompany();
    // A line manager leads their own department, so the outsider works in another one.
    $other = Department::withoutGlobalScopes()->create(['company_id' => $c['company']->id, 'name' => 'Sales']);
    $outsider = $c['staff']->replicate()->fill(['department_id' => $other->id, 'user_id' => null, 'employee_code' => 'E-OUT', 'display_name' => 'Outside O', 'work_email' => 'out@x.com', 'reporting_manager_id' => null]);
    $outsider->save();
    closeDays('2026-02-04 09:00');
    $range = '?from=2026-02-02&to=2026-02-04';

    test()->actingAs($c['hr']);
    foreach (['', '/history', '/work-from-home', '/dashboard', '/corrections', '/work-from-home/requests', '/policies', '/assignment'] as $page) {
        test()->get('/attendance'.$page)->assertOk();
    }
    test()->get('/attendance/dashboard'.$range)->assertSee('Outside O')->assertSee('Staff S');
    Livewire::test(Attendance\Records::class)->call('export')->assertFileDownloaded();

    test()->actingAs($c['managerUser']);
    test()->get('/attendance/dashboard'.$range)->assertOk()->assertSee('Staff S')->assertDontSee('Outside O');
    test()->get('/attendance/policies')->assertForbidden();
    Livewire::test(Attendance\Records::class)->call('export')->assertForbidden();

    test()->actingAs($c['staffUser']);
    foreach (['/dashboard', '/corrections', '/work-from-home/requests', '/policies', '/assignment'] as $page) {
        test()->get('/attendance'.$page)->assertForbidden();
    }
    $day = AttendanceDay::where('employee_id', $c['staff']->id)->first();
    Livewire::test(Attendance\History::class)->set('detailId', $day->id)->assertSee('Counted under');
});

test('HR sets up a policy and an assignment, and equal priorities are refused', function () {
    $c = attendanceCompany();
    test()->actingAs($c['hr']);
    Livewire::test(Attendance\Policies::class)->call('open')->set('form.name', 'Flexible')->set('form.late_grace_minutes', 30)->set('form.status', 'active')->call('save')->assertHasNoErrors();
    $id = AttendancePolicy::where('name', 'Flexible')->value('id');
    $form = Livewire::test(Attendance\AssignmentRules::class)->call('open')->set('form.attendance_policy_id', $id)->set('form.employee_id', $c['staff']->id);
    $form->call('save')->assertHasErrors('form.priority');
    $form->set('form.priority', 5)->call('save')->assertHasNoErrors()->set('testId', $c['staff']->id)->assertSee('Flexible');
    expect(punchDay($c['staff'], '2026-02-03', ['in' => '09:25'])->late_minutes)->toBe(0);
});
