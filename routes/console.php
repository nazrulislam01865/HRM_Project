<?php

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\AccessApprovals;
use App\Services\Attendance\DayBuilder;
use App\Services\DocumentService;
use App\Services\Leave\Entitlements;
use App\Services\SlaEngine;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily: remind employees about documents due in 3 days (only where HR ticked "send reminder").
Artisan::command('documents:remind', function () {
    $service = app(DocumentService::class);
    $due = EmployeeDocument::withoutGlobalScopes()->with('employee')
        ->where('status', 'sent')->whereNull('accepted_at')->where('remind_before_due', true)
        ->whereHas('employee', fn ($q) => $q->whereNull('archived_at'))
        ->whereDate('due_at', now()->addDays(3)->toDateString())
        ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->startOfDay()))
        ->get();
    foreach ($due as $assignment) {
        $service->remind($assignment);
    }
    $this->info("Sent {$due->count()} reminder(s).");
})->purpose('Remind employees about HR documents due in 3 days');

Schedule::command('documents:remind')->dailyAt('08:00');

// Daily: end temporary roles after their last day; warn the holder and the requester 7 days and 1 day before.
Artisan::command('access:sweep', function () {
    [$ended, $warned] = app(AccessApprovals::class)->sweep();
    $this->info("Ended $ended temporary role(s), sent $warned warning(s).");
})->purpose('End expired temporary roles and warn before they end');

Schedule::command('access:sweep')->dailyAt('00:15');

// Every 15 minutes: remind approvers of waiting items and escalate the ones past their SLA.
Artisan::command('approvals:sla', function () {
    [$reminders, $escalations] = app(SlaEngine::class)->run();
    $this->info("Sent $reminders reminder(s), made $escalations escalation(s).");
})->purpose('Remind and escalate approvals that are past their SLA');

Schedule::command('approvals:sla')->everyFifteenMinutes();

// Daily: post leave grants, monthly accruals and carry-forward (safe to run twice), and keep "On Leave" current.
Artisan::command('leave:daily', function () {
    $posted = app(Entitlements::class)->run();
    app(Entitlements::class)->syncStatuses();
    $this->info("Posted $posted leave ledger row(s).");
})->purpose('Post leave entitlements and update who is on leave');

Schedule::command('leave:daily')->dailyAt('00:30');

// Hourly, because the day ends at a different time in each country: close days with nothing or no check-out recorded.
Artisan::command('attendance:close', function () {
    app(DayBuilder::class)->fill(Employee::withoutGlobalScopes()->whereNull('archived_at')->get(), now()->subDays(7)->toDateString(), now()->toDateString());
    $this->info('Attendance days are up to date.');
})->purpose('Close attendance days: absent, on leave, holiday, missing check-out');

Schedule::command('attendance:close')->hourlyAt(10)->withoutOverlapping();
