<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use Livewire\Component;

class Dashboard extends Component
{
    /** Where each onboarding step is completed. */
    private const STEP_LINKS = [
        'Personal Information' => ['employees.edit', 'personal'],
        'Education' => ['employees.edit', 'education'],
        'Employment History' => ['employees.edit', 'employment'],
        'Documents' => ['employees.edit', 'documents'],
        'Submit profile' => ['employees.edit', 'personal'],
        'Accept HR documents' => ['employees.show', 'hrdocs'],
    ];

    public function render()
    {
        $user = auth()->user();
        $me = Employee::with(['department', 'position', 'manager'])->where('user_id', $user->id)->first();

        $tasks = [];
        $pendingDocs = collect();
        if ($me) {
            foreach ($me->onboardingSteps() as $label => $done) {
                if (! $done && isset(self::STEP_LINKS[$label])) {
                    [$route, $tab] = self::STEP_LINKS[$label];
                    $tasks[] = ['label' => $label, 'url' => route($route, ['employee' => $me, 'tab' => $tab])];
                }
            }
            $pendingDocs = $me->documents()->whereNull('accepted_at')->whereNull('declined_at')->latest('assigned_at')->get();
        }

        return view('livewire.dashboard', [
            'me' => $me,
            'tasks' => $tasks,
            'pendingDocs' => $pendingDocs,
            'percent' => $me?->onboardingPercent(),
            'deadline' => $me && ! $me->profile?->submitted_at ? $me->deadline() : null,
            'requests' => $me ? ProfileChangeRequest::where('employee_id', $me->id)->latest()->limit(3)->get() : collect(),
            'notifications' => $user->notifications()->latest()->limit(5)->get(),
            'employees' => $user->can('directory.view') ? Employee::count() : null,
            // A Line Manager's team (people reporting to them), shown instead of company-wide figures.
            'teamSize' => $me ? Employee::where('reporting_manager_id', $me->id)->count() : 0,
            'decides' => $user->can('profile_changes.approve'),
            'awaitingReview' => $user->can('profile_changes.view') ? \App\Livewire\ProfileChangeReview::reviewable($user)->where('status', 'pending')->count() : null,
            'teamDocs' => $user->can('tracking.view') && $user->scopeFor('tracking') !== 'all',
            'unsigned' => $user->can('tracking.view') ? \App\Models\EmployeeDocument::sent()->whereNull('accepted_at')
                ->when($user->scopeFor('tracking') !== 'all', fn ($q) => $q->whereHas('employee', fn ($e) => \App\Support\Access::limit($e, $user, 'tracking')))
                ->count() : null,
        ]);
    }
}
