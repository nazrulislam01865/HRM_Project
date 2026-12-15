<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily: remind employees about documents due in 3 days (only where HR ticked "send reminder").
Artisan::command('documents:remind', function () {
    $service = app(\App\Services\DocumentService::class);
    $due = \App\Models\EmployeeDocument::withoutGlobalScopes()->with('employee')
        ->where('status', 'sent')->whereNull('accepted_at')->where('remind_before_due', true)
        ->whereDate('due_at', now()->addDays(3)->toDateString())
        ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->startOfDay()))
        ->get();
    foreach ($due as $assignment) {
        $service->remind($assignment);
    }
    $this->info("Sent {$due->count()} reminder(s).");
})->purpose('Remind employees about HR documents due in 3 days');

\Illuminate\Support\Facades\Schedule::command('documents:remind')->dailyAt('08:00');
