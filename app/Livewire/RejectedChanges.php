<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Rejected profile changes that still need the employee: fix and send again, keep things as they were,
 * or ask someone ranked above the reviewer for a second review with a note.
 */
class RejectedChanges extends Component
{
    public int $employeeId;

    public ?int $appealing = null;

    public string $note = '';

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
    }

    /** Only the employee themself acts on their rejections. */
    private function mine(int $id): ProfileChangeRequest
    {
        $employee = Employee::findOrFail($this->employeeId);
        abort_unless($employee->user_id === auth()->id(), 403);

        return ProfileChangeRequest::where('employee_id', $employee->id)->findOrFail($id);
    }

    public function keep(int $id): void
    {
        $request = $this->mine($id);
        abort_unless($request->follow_up === 'open' && $request->canKeep(), 422);
        $request->update(['follow_up' => 'kept']);
        AuditLog::record('Rejected profile change kept as it was', 'Employee', $request->employee->employee_code.' '.$request->employee->display_name);
        session()->flash('status', 'Done. Your profile stays as it was.');
    }

    public function startAppeal(int $id): void
    {
        $this->mine($id);
        $this->appealing = $id;
        $this->note = '';
        $this->resetValidation();
    }

    public function cancelAppeal(): void
    {
        $this->appealing = null;
    }

    public function appeal(): void
    {
        $request = $this->mine((int) $this->appealing);
        abort_unless($request->follow_up === 'open', 422);
        $this->validate(['note' => ['required', 'string', 'min:10', 'max:1000']], [], ['note' => 'note']);
        $reviewers = $request->secondReviewers();
        if ($reviewers->isEmpty()) {
            $this->addError('note', 'There is no one above the reviewer to ask. Please fix the information and send it again.');

            return;
        }
        $request->update(['follow_up' => 'appealed', 'appeal_note' => trim($this->note), 'appealed_at' => now(), 'appeal_reply' => null]);
        foreach ($reviewers as $reviewer) {
            DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'type' => 'profile-change-appeal', 'notifiable_type' => User::class, 'notifiable_id' => $reviewer->id,
                'data' => ['title' => 'Second review asked: '.$request->employee->display_name,
                    'body' => 'Rejected by '.($request->decider?->name ?? 'HR').'. Their note: '.Str::limit(trim($this->note), 140),
                    'action_url' => route('profile-changes'), 'subject_type' => 'profile_change', 'subject_id' => $request->id]]);
        }
        AuditLog::record('Second review asked', 'Employee', $request->employee->employee_code.' '.$request->employee->display_name, ['note' => trim($this->note)]);
        $this->appealing = null;
        session()->flash('status', 'Sent to '.$reviewers->pluck('name')->implode(', ').' for a second review.');
    }

    /** Which profile tab holds a change, for the "Fix it" link. */
    public static function tabFor(string $key): string
    {
        return match ($key) {
            'education' => 'education',
            'employment' => 'employment',
            'id_document', 'attachments' => 'documents',
            default => 'personal',
        };
    }

    public function render()
    {
        $employee = Employee::find($this->employeeId);

        return view('livewire.rejected-changes', [
            'employee' => $employee,
            'isMe' => $employee?->user_id === auth()->id(),
            'items' => ProfileChangeRequest::with('decider')->where('employee_id', $this->employeeId)
                ->whereIn('follow_up', ProfileChangeRequest::UNRESOLVED)->latest()->get(),
        ]);
    }
}
