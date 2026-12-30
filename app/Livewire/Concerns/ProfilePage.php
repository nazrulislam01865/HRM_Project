<?php

namespace App\Livewire\Concerns;

use App\Models\DocumentCategory;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Support\Access;
use Livewire\Attributes\Url;

/**
 * Shared by View Profile and Edit Profile: the header card, the HR Documents
 * tab and the Profile Change History tab show the same data on both pages.
 */
trait ProfilePage
{
    /** HR Documents tab filter: all | action | signed | onboarding | career */
    #[Url(as: 'docs', except: 'all')]
    public string $docFilter = 'all';

    /** @return array<string, mixed> */
    protected function profilePageData(Employee $employee): array
    {
        $employee->loadMissing(['department', 'position', 'profile', 'manager']);

        // Signing is on the Review & Sign screen; this tab lists them (newest first, anything waiting on top).
        // HR also sees what is not sent yet (drafts and documents waiting for the profile); the employee never does.
        $mayOpen = Access::seesHrDocuments(auth()->user(), $employee);
        $hrView = $employee->user_id !== auth()->id() && auth()->user()->can('tracking.update') && $mayOpen;
        $all = ($hrView ? EmployeeDocument::where('employee_id', $employee->id)->whereIn('status', ['sent', 'draft', 'scheduled']) : $employee->documents())
            ->with('template')->orderByDesc('assigned_at')->get()
            ->sortBy(fn ($d) => $d->needsAction() ? 0 : 1)->values();
        $stages = $all->map->stage()->unique();
        $filters = ['all' => 'All', 'action' => 'Action Required', 'signed' => 'Signed'];
        if ($stages->count() > 1) {
            $filters += collect(DocumentCategory::STAGES)->only($stages->all())->all();
        }
        $match = fn ($d, $key) => match ($key) {
            'action' => $d->needsAction(),
            'signed' => $d->state() === 'completed',
            'onboarding', 'career' => $d->stage() === $key,
            default => true,
        };
        if (! isset($filters[$this->docFilter])) {
            $this->docFilter = 'all';
        }
        $requests = $employee->changeRequests()->latest()->get();
        $user = auth()->user();

        return [
            'documents' => $all->filter(fn ($d) => $match($d, $this->docFilter))->values(),
            'docFilters' => $filters,
            'docCounts' => collect($filters)->map(fn ($label, $key) => $all->filter(fn ($d) => $match($d, $key))->count())->all(),
            'mayOpenDocs' => $mayOpen,
            'hasCareer' => $stages->contains('career'),
            'requests' => $requests,
            'awaitingHr' => $requests->contains('status', 'pending'),
            'isOwner' => $user->can('update', $employee),
            'canReview' => $user->can('review', $employee),
            'steps' => $employee->onboardingSteps(),
            'percent' => $employee->onboardingPercent(),
            'workDetails' => [
                'Employee ID' => $employee->employee_code,
                'Display name' => $employee->display_name,
                'Work email' => $employee->work_email,
                'Department' => $employee->department?->name,
                'Position' => $employee->position?->name,
                'Join date' => $employee->join_date?->format('j M Y'),
                'Work country' => $employee->work_country,
                'Office city' => $employee->office_city,
                'Employment type' => $employee->employment_type,
                'Work arrangement' => $employee->work_arrangement === 'Office' ? 'On-site (Office)' : $employee->work_arrangement,
                'Reporting manager' => $employee->manager?->display_name,
                'Office / site' => $employee->office_site,
                'Work phone' => $employee->work_phone,
                'Profile completion deadline' => $employee->deadline()->format('j M Y'),
            ],
        ];
    }
}
