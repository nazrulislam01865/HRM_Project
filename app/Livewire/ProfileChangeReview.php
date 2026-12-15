<?php

namespace App\Livewire;

use App\Models\ProfileChangeRequest;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;

class ProfileChangeReview extends Component
{
    /** @var array<int, array<int, string>> request id => selected change keys */
    public array $selected = [];

    public function decide(int $requestId, string $decision): void
    {
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);

        $request = ProfileChangeRequest::with('employee.user')->findOrFail($requestId);
        $keys = $this->selected[$requestId] ?? [];
        if ($keys === []) {
            $this->addError("selected.$requestId", 'Select at least one change.');

            return;
        }

        $changes = $request->changes;
        $profile = $request->employee->profileRecord();
        $data = $profile->data ?? [];

        foreach ($changes as &$change) {
            if ($change['decision'] === 'pending' && in_array($change['key'], $keys, true)) {
                $change['decision'] = $decision;
                $payload = $change['payload'] ?? null;

                if ($decision === 'approved') {
                    match ($change['key']) {
                        'education' => $profile->education = $payload,
                        'employment' => $profile->employment = $payload,
                        'id_document' => $profile->fill(['id_document_path' => $payload['path'], 'id_document_name' => $payload['name']]),
                        default => $data[$change['key']] = $change['requested'],
                    };
                } elseif ($change['key'] === 'id_document' && $payload) {
                    Storage::disk('local')->delete($payload['path']);
                }
            }
        }
        unset($change);

        $pending = collect($changes)->where('decision', 'pending')->count();
        $approved = collect($changes)->where('decision', 'approved')->count();
        $status = $pending > 0 ? 'pending' : ($approved === 0 ? 'rejected' : (collect($changes)->where('decision', 'rejected')->count() ? 'partial' : 'approved'));

        $profile->data = $data;
        $profile->save();
        \App\Models\AuditLog::record('Profile change '.$decision, 'Employee', $request->employee->employee_code.' '.$request->employee->display_name, ['fields' => $keys]);
        $request->update([
            'changes' => $changes, 'status' => $status,
            'decided_by' => $pending === 0 ? auth()->id() : null,
            'decided_at' => $pending === 0 ? now() : null,
        ]);

        if ($request->employee->user && $pending === 0) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'profile-change-decided',
                'notifiable_type' => $request->employee->user::class, 'notifiable_id' => $request->employee->user->id,
                'data' => ['title' => 'Profile change '.$status, 'body' => 'HR reviewed your profile change request.'],
            ]);
        }

        unset($this->selected[$requestId]);
        $this->resetErrorBag();
    }

    public function render()
    {
        $requests = ProfileChangeRequest::with('employee')->orderByRaw("status = 'pending' desc")->latest()->limit(30)->get();

        // Each request needs an array to bind its checkboxes to. Without it Livewire treats
        // selected.<id> as one true/false value, so ticking one box ticks them all.
        foreach ($requests as $request) {
            if (! is_array($this->selected[$request->id] ?? null)) {
                $this->selected[$request->id] = [];
            }
        }

        return view('livewire.profile-change-review', ['requests' => $requests]);
    }
}
