<?php

namespace App\Livewire;

use App\Models\Employee;
use Livewire\Component;

class ProfileView extends Component
{
    public Employee $employee;

    #[\Livewire\Attributes\Url]
    public string $tab = 'personal';

    public function mount(Employee $employee): void
    {
        abort_unless(auth()->user()->can('view', $employee), 403);
        $this->employee = $employee;
        if (! in_array($this->tab, ['personal', 'education', 'employment', 'hrdocs', 'history'], true)) {
            $this->tab = 'personal';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['personal', 'education', 'employment', 'hrdocs', 'history'], true)) {
            $this->tab = $tab;
        }
    }

    /** HR Documents tab filter: all | action | signed | onboarding | career */
    #[\Livewire\Attributes\Url(except: '')]
    public string $from = '';

    #[\Livewire\Attributes\Url(as: 'docs', except: 'all')]
    public string $docFilter = 'all';
    public function render()
    {
        $this->employee->load(['department', 'position', 'profile']);

        // Signing is on the Review & Sign screen; this tab lists them (newest first, anything waiting on top).
        $all = $this->employee->documents()->with('template')->orderByDesc('assigned_at')->get()
            ->sortBy(fn ($d) => $d->needsAction() ? 0 : 1)->values();
        $stages = $all->map->stage()->unique();
        $filters = ['all' => 'All', 'action' => 'Action Required', 'signed' => 'Signed'];
        if ($stages->count() > 1) {
            $filters += collect(\App\Models\DocumentCategory::STAGES)->only($stages->all())->all();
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

        return view('livewire.profile-view', [
            'back' => \App\Support\BackLink::for($this->from, ['employee' => $this->employee->id]),
            'documents' => $all->filter(fn ($d) => $match($d, $this->docFilter))->values(),
            'docFilters' => $filters,
            'docCounts' => collect($filters)->map(fn ($label, $key) => $all->filter(fn ($d) => $match($d, $key))->count())->all(),
            'hasCareer' => $stages->contains('career'),
            'profile' => $this->employee->profile,
            'sections' => config('profile.sections'),
            'steps' => $this->employee->onboardingSteps(),
            'percent' => $this->employee->onboardingPercent(),
            'requests' => $this->employee->changeRequests()->latest()->get(),
            'isOwner' => auth()->user()->can('update', $this->employee),
        ]);
    }
}
