<?php

namespace App\Livewire;

use App\Models\EmployeeProfile;
use App\Models\ProfileChangeRequest;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ProfileChangeReview extends Component
{
    use WithPagination;

    /** Which bucket of requests is shown: pending (includes partially-approved), approved, rejected. */
    #[Url(as: 'tab')]
    public string $tab = 'pending';

    /** @var array<int, array<int, string>> request id => selected change keys */
    public array $selected = [];

    /** @var array<int, bool> request id => composing a rejection for it right now */
    public array $rejecting = [];

    /** @var array<int, string> request id => rejection comment being typed */
    public array $comment = [];

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['pending', 'approved', 'partial', 'rejected'], true)) {
            $this->tab = $tab;
            $this->resetPage();
        }
    }

    /** Toggle every still-pending key of one request between selected and cleared. */
    public function toggleRequestAll(int $requestId): void
    {
        $request = self::reviewable()->findOrFail($requestId);
        $pendingKeys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
        $current = $this->selected[$requestId] ?? [];

        $this->selected[$requestId] = count(array_intersect($pendingKeys, $current)) === count($pendingKeys)
            ? []
            : $pendingKeys;
    }

    /** Toggle every still-pending key of every pending/partial request, not just this page. */
    public function toggleSelectAllAcrossEmployees(): void
    {
        $allSelected = $this->allAcrossSelected();
        $requests = self::reviewable()->where('status', 'pending')->get();

        foreach ($requests as $request) {
            $pendingKeys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
            $this->selected[$request->id] = $allSelected ? [] : $pendingKeys;
        }
    }

    public function startReject(int $requestId): void
    {
        if (($this->selected[$requestId] ?? []) === []) {
            $this->addError("selected.$requestId", 'Select at least one change.');

            return;
        }
        $this->rejecting[$requestId] = true;
    }

    public function cancelReject(int $requestId): void
    {
        unset($this->rejecting[$requestId], $this->comment[$requestId]);
    }

    #[\App\Support\RequiresPermission('profile_changes.approve')]
    public function decide(int $requestId, string $decision): void
    {
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);

        $keys = $this->selected[$requestId] ?? [];
        if ($keys === []) {
            $this->addError("selected.$requestId", 'Select at least one change.');

            return;
        }

        $comment = trim($this->comment[$requestId] ?? '');
        if ($decision === 'rejected' && $comment === '') {
            $this->addError("comment.$requestId", 'A rejection comment is required.');

            return;
        }

        $this->apply($requestId, $decision, $keys, $comment);

        unset($this->selected[$requestId], $this->rejecting[$requestId], $this->comment[$requestId]);
        $this->resetErrorBag();
    }

    /** The top bar's "Approve All Selected": approves every selection that isn't mid-rejection. */
    #[\App\Support\RequiresPermission('profile_changes.approve')]
    public function approveAllSelected(): void
    {
        foreach ($this->selected as $requestId => $keys) {
            if ($keys === [] || ($this->rejecting[$requestId] ?? false)) {
                continue;
            }
            $this->apply($requestId, 'approved', $keys, '');
            unset($this->selected[$requestId]);
        }
        $this->resetErrorBag();
    }

    private function apply(int $requestId, string $decision, array $keys, string $comment): void
    {
        $request = self::reviewable()->with('employee.user')->findOrFail($requestId);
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
        \App\Models\AuditLog::record('Profile change '.$decision, 'Employee', $request->employee->employee_code.' '.$request->employee->display_name, ['fields' => $keys] + ($comment !== '' ? ['comment' => $comment] : []));
        $request->update([
            'changes' => $changes, 'status' => $status,
            'decided_by' => $pending === 0 ? auth()->id() : null,
            'decided_at' => $pending === 0 ? now() : null,
        ]);

        // Nothing of this employee's is left to check: documents waiting for their details can go out
        // (whichever request was decided last, so a correction sent meanwhile cannot leave them stuck).
        if ($pending === 0 && $request->employee->profile?->submitted_at
            && ! $request->employee->changeRequests()->where('status', 'pending')->exists()) {
            app(\App\Services\DocumentService::class)->releaseWaiting($request->employee);
        }

        if ($request->employee->user && $pending === 0) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'profile-change-decided',
                'notifiable_type' => $request->employee->user::class, 'notifiable_id' => $request->employee->user->id,
                // Links to the employee's change history, where each field's decision and HR comment are shown.
                'data' => ['title' => 'Profile change '.$status, 'body' => 'HR reviewed your profile change request. Open it to see the decision and any comment.',
                    'action_url' => route('employees.show', ['employee' => $request->employee_id, 'tab' => 'history'])],
            ]);
        }
    }

    private function allAcrossSelected(): bool
    {
        return self::reviewable()->where('status', 'pending')->get()->every(function ($request) {
            $pendingKeys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
            $current = $this->selected[$request->id] ?? [];

            return $pendingKeys === [] || count(array_intersect($pendingKeys, $current)) === count($pendingKeys);
        });
    }

    /**
     * Requests this reviewer may see: employees inside their scope, never their own
     * (a person's own requests are on their profile, and nobody approves their own).
     */
    public static function reviewable(?\App\Models\User $user = null): \Illuminate\Database\Eloquent\Builder
    {
        $user ??= auth()->user();
        $employees = \App\Support\Access::limit(\App\Models\Employee::query(), $user, 'profile_changes')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->select('id');

        return ProfileChangeRequest::query()->whereIn('employee_id', $employees);
    }

    public function render()
    {
        $counts = [
            'pending' => self::reviewable()->where('status', 'pending')->count(),
            'approved' => self::reviewable()->where('status', 'approved')->count(),
            'partial' => self::reviewable()->where('status', 'partial')->count(),
            'rejected' => self::reviewable()->where('status', 'rejected')->count(),
        ];

        $statuses = match ($this->tab) {
            'approved' => ['approved'],
            'partial' => ['partial'],
            'rejected' => ['rejected'],
            default => ['pending'],
        };

        $requests = self::reviewable()->with('employee')
            ->whereIn('status', $statuses)
            ->orderByRaw("status = 'pending' desc")
            ->latest()
            ->paginate(5);

        // Each request needs an array to bind its checkboxes to. Without it Livewire treats
        // selected.<id> as one true/false value, so ticking one box ticks them all.
        foreach ($requests as $request) {
            if (! is_array($this->selected[$request->id] ?? null)) {
                $this->selected[$request->id] = [];
            }
        }

        return view('livewire.profile-change-review', [
            'requests' => $requests, 'counts' => $counts, 'allAcrossSelected' => $this->allAcrossSelected(),
        ]);
    }
}
