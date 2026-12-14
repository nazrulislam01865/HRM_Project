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
        if (! in_array($this->tab, ['personal', 'education', 'employment', 'documents', 'hrdocs', 'history'], true)) {
            $this->tab = 'personal';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['personal', 'education', 'employment', 'documents', 'hrdocs', 'history'], true)) {
            $this->tab = $tab;
        }
    }

    public ?int $openDocId = null;

    public string $signature = '';

    public bool $confirmRead = false;

    public function openDocument(int $id): void
    {
        $this->openDocId = $this->employee->documents()->findOrFail($id)->id;
        $this->reset('signature', 'confirmRead');
        $this->resetValidation();
    }

    public function accept(): void
    {
        abort_unless(auth()->user()->can('update', $this->employee), 403);

        $doc = $this->employee->documents()->findOrFail($this->openDocId);
        abort_if($doc->accepted_at, 422, 'This document is already accepted.');

        $names = array_filter([
            $this->employee->display_name,
            $this->employee->profile?->data['full_legal_name'] ?? null,
        ]);
        $this->validate([
            'confirmRead' => ['accepted'],
            'signature' => ['required', 'string', function ($attr, $value, $fail) use ($names) {
                if (! in_array(mb_strtolower(trim($value)), array_map('mb_strtolower', $names), true)) {
                    $fail('Type your name exactly as it appears on your profile.');
                }
            }],
        ], ['confirmRead.accepted' => 'Confirm that you have read the document.']);

        $doc->update(['accepted_at' => now(), 'signature_name' => trim($this->signature)]);
        \App\Models\AuditLog::record('Document accepted', 'Employee', $this->employee->employee_code.' '.$this->employee->display_name, ['document' => $doc->title.' v'.$doc->version]);
        $this->reset('openDocId', 'signature', 'confirmRead');
        session()->flash('status', 'Document accepted.');
    }

    public function render()
    {
        $this->employee->load(['department', 'position', 'profile']);

        return view('livewire.profile-view', [
            'profile' => $this->employee->profile,
            'sections' => config('profile.sections'),
            'steps' => $this->employee->onboardingSteps(),
            'percent' => $this->employee->onboardingPercent(),
            'requests' => $this->employee->changeRequests()->latest()->get(),
            'documents' => $this->employee->documents()->orderBy('assigned_at')->get(),
            'isOwner' => auth()->user()->can('update', $this->employee),
        ]);
    }
}
