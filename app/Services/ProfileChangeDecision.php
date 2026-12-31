<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\EmployeeProfile;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Applies a decision (approve or reject) to chosen items of a profile change request. Used by reviewers, and when the process needs no approval. */
class ProfileChangeDecision
{
    /** @param  array<int, string>  $keys  the change keys being decided */
    public function decide(ProfileChangeRequest $request, string $decision, array $keys, string $comment, ?User $by, bool $automatic = false, bool $override = false): void
    {
        DB::transaction(function () use ($request, $decision, $keys, $comment, $by, $automatic, $override) {
            // One decision at a time, so two approvers cannot decide the same step.
            $request->setRawAttributes(ProfileChangeRequest::withoutGlobalScopes()->lockForUpdate()->findOrFail($request->id)->getAttributes(), true);
            $this->apply($request, $decision, $keys, $comment, $by, $automatic, $override);
        });
    }

    private function apply(ProfileChangeRequest $request, string $decision, array $keys, string $comment, ?User $by, bool $automatic, bool $override): void
    {
        $routing = app(ApprovalRouting::class);
        if ($by) {
            $routing->authorize('profile_changes', $request->id, $by, $override, $decision === 'approved');
        }
        $waiting = $routing->current('profile_changes', $request->id);
        // Another step follows: nothing is applied yet, so this approver has to agree to everything that is left.
        if ($by && $decision === 'approved' && $waiting && ($routing->next($waiting, $by) || $waiting->pool === 'group')) {
            if (collect($request->changes)->where('decision', 'pending')->pluck('key')->diff($keys)->isNotEmpty()) {
                throw ValidationException::withMessages(['selected.'.$request->id => 'Someone else approves after you. Reject what is wrong first, then approve all the rest together.']);
            }
            if ($routing->advance('profile_changes', $request->id, $by, $comment, $override)) {
                return;
            }
        }
        $request->loadMissing('employee.user');
        $changes = $request->changes;
        $profile = $request->employee->profileRecord();
        $data = $profile->data ?? [];
        $before = [...array_keys($profile->files()), ...collect($request->changes)->flatMap(fn ($c) => array_keys(EmployeeProfile::filesIn($c['payload'] ?? null)))->all()];

        foreach ($changes as &$change) {
            if ($change['decision'] === 'pending' && in_array($change['key'], $keys, true)) {
                $change['decision'] = $decision;
                $payload = $change['payload'] ?? null;

                if ($decision === 'approved') {
                    match ($change['key']) {
                        'education' => $profile->education = $payload,
                        'employment' => $profile->employment = $payload,
                        'id_document' => $profile->fill(array_filter([
                            'id_document_path' => $payload['path'] ?? null,
                            'id_document_name' => $payload['name'] ?? null,
                            'id_document_type' => $payload['type'] ?? null,
                            'id_document_number' => $payload['number'] ?? null,
                        ], fn ($v) => $v !== null)),
                        'attachments' => $profile->attachments = $payload,
                        default => $data[$change['key']] = $change['requested'],
                    };
                } else {
                    $change['comment'] = $comment;
                    if (! empty($change['initial'])) {
                        // Part of a first submission: the rejected information is taken off the profile.
                        match ($change['key']) {
                            'education' => $profile->education = [],
                            'employment' => $profile->employment = [],
                            'id_document' => $profile->fill(['id_document_path' => null, 'id_document_name' => null, 'id_document_type' => null, 'id_document_number' => null]),
                            'attachments' => $profile->attachments = [],
                            default => $data[$change['key']] = '',
                        };
                    }
                }
            }
        }
        unset($change);

        $pending = collect($changes)->where('decision', 'pending')->count();
        $approved = collect($changes)->where('decision', 'approved')->count();
        $status = $pending > 0 ? 'pending' : ($approved === 0 ? 'rejected' : (collect($changes)->where('decision', 'rejected')->count() ? 'partial' : 'approved'));

        $profile->data = $data;
        $profile->save();
        $request->changes = $changes;
        $request->status = $status;
        $request->save();
        $profile->pruneFiles($before);
        $this->audit($automatic ? null : $by, 'Profile change '.$decision, $request, ['fields' => $keys] + ($comment !== '' ? ['comment' => $comment] : []));
        $rejected = collect($changes)->where('decision', 'rejected');
        $request->update([
            'changes' => $changes, 'status' => $status,
            'decided_by' => $pending === 0 ? $by?->id : null,
            'decided_at' => $pending === 0 ? now() : null,
            'follow_up' => $pending === 0 && $rejected->isNotEmpty() ? 'open' : null,
        ]);

        if ($pending === 0) {
            app(ApprovalRouting::class)->settle('profile_changes', $request->id, $status === 'rejected' ? 'rejected' : 'approved', $by, $comment);
        }

        // Nothing of this employee's is left to check: documents waiting for their details can go out
        // (whichever request was decided last, so a correction sent meanwhile cannot leave them stuck).
        if ($pending === 0 && $request->employee->profile?->submitted_at
            && ! $request->employee->changeRequests()->where('status', 'pending')->exists()) {
            app(DocumentService::class)->releaseWaiting($request->employee);
        }

        if ($request->employee->user && $pending === 0) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'profile-change-decided',
                'notifiable_type' => $request->employee->user::class, 'notifiable_id' => $request->employee->user->id,
                // Links to the employee's change history, where each field's decision and HR comment are shown.
                'data' => $rejected->isNotEmpty() ? [
                    'title' => 'Action needed: '.$rejected->count().' profile '.Str::plural('change', $rejected->count()).' rejected',
                    'body' => 'Reason: '.$rejected->pluck('comment')->filter()->unique()->implode(' / ').'. Fix and send again, or ask for a second review.',
                    'action_url' => route('employees.show', ['employee' => $request->employee_id, 'tab' => 'history']),
                ] : ['title' => 'Profile change '.$status, 'body' => 'HR reviewed your profile change request. Open it to see the decision and any comment.',
                    'action_url' => route('employees.show', ['employee' => $request->employee_id, 'tab' => 'history'])],
            ]);
        }
    }

    private function audit(?User $by, string $event, ProfileChangeRequest $request, array $changes): void
    {
        $label = $request->employee->employee_code.' '.$request->employee->display_name;
        if ($by) {
            AuditLog::record($event, 'Employee', $label, $changes);

            return;
        }
        AuditLog::create(['company_id' => $request->company_id, 'actor_name' => 'System', 'event' => $event, 'record_type' => 'Employee', 'record_label' => $label, 'changes' => $changes]);
    }
}
