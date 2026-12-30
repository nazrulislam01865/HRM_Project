<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Services\ProfileChangeDecision;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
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

    #[RequiresPermission('profile_changes.approve')]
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
    #[RequiresPermission('profile_changes.approve')]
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
        $request = self::reviewable()->findOrFail($requestId);
        $routing = app(ApprovalRouting::class);
        $waiting = $routing->current('profile_changes', $request->id);
        // A Super Admin may decide what was assigned to someone else; that ends it, and the log says so.
        $over = $waiting !== null && ! $routing->canDecide(auth()->user(), $waiting) && auth()->user()->isSuperAdmin();
        app(ProfileChangeDecision::class)->decide($request, $decision, $keys, $comment, auth()->user(), final: $over);
    }

    /** Rejections the employee asked this user to look at again. */
    private function appeals()
    {
        return self::reviewable()->with(['employee', 'decider'])->where('follow_up', 'appealed')->oldest('appealed_at')->get()
            ->filter(fn (ProfileChangeRequest $r) => $r->secondReviewers()->contains('id', auth()->id()))->values();
    }

    /** @var array<int, string> request id => reply when keeping a rejection */
    public array $appealReply = [];

    #[RequiresPermission('profile_changes.approve')]
    public function overturn(int $requestId): void
    {
        $request = $this->appeals()->firstWhere('id', $requestId) ?? abort(403);
        $keys = collect($request->rejectedChanges())->pluck('key')->all();
        $reopened = [];
        foreach ($request->changes as $change) {
            if (in_array($change['key'], $keys, true)) {
                $change['decision'] = 'pending';
                unset($change['comment']);
            }
            $reopened[] = $change;
        }
        ProfileChangeRequest::whereKey($request->id)->update(['changes' => json_encode($reopened), 'status' => 'pending']);
        $this->apply($request->id, 'approved', $keys, '');
        $request->refresh()->update(['follow_up' => 'overturned', 'appeal_decided_by' => auth()->id(), 'appeal_decided_at' => now()]);
        AuditLog::record('Rejection overturned on second review', 'Employee', $request->employee->employee_code.' '.$request->employee->display_name, ['fields' => $keys]);
        session()->flash('status', 'Approved on second review. '.$request->employee->display_name.' has been told.');
    }

    #[RequiresPermission('profile_changes.approve')]
    public function uphold(int $requestId): void
    {
        $request = $this->appeals()->firstWhere('id', $requestId) ?? abort(403);
        $reply = trim($this->appealReply[$requestId] ?? '');
        if (mb_strlen($reply) < 5) {
            $this->addError('appealReply.'.$requestId, 'Tell the employee why the rejection stays.');

            return;
        }
        // Back to the employee: they now fix the information (or keep it as it was, when allowed).
        $request->update(['follow_up' => 'open', 'appeal_reply' => $reply, 'appeal_decided_by' => auth()->id(), 'appeal_decided_at' => now()]);
        if ($request->employee->user_id) {
            DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'type' => 'profile-change-decided', 'notifiable_type' => User::class, 'notifiable_id' => $request->employee->user_id,
                'data' => ['title' => 'Second review: rejection kept', 'body' => $reply.' Please fix the information and send it again.',
                    'action_url' => route('employees.show', ['employee' => $request->employee_id, 'tab' => 'history'])]]);
        }
        AuditLog::record('Rejection kept on second review', 'Employee', $request->employee->employee_code.' '.$request->employee->display_name, ['reply' => $reply]);
        unset($this->appealReply[$requestId]);
        session()->flash('status', 'Rejection kept. '.$request->employee->display_name.' has been told.');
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
    public static function reviewable(?User $user = null): Builder
    {
        $user ??= auth()->user();
        $employees = Access::limit(Employee::query(), $user, 'profile_changes')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->select('id');

        $query = ProfileChangeRequest::query()->whereIn('employee_id', $employees);
        if (! $user->isSuperAdmin()) {
            // A request routed to one person (their Reporting Manager, a role...) is decided by them, not by every HR approver.
            $query->where(fn ($q) => $q
                ->whereDoesntHave('assignment', fn ($a) => $a->where('status', 'pending')->where(fn ($w) => $w->whereNotNull('approver_id')->orWhere('pool', 'role')))
                ->orWhereHas('assignment', fn ($a) => $a->where('status', 'pending')->where('approver_id', $user->id)));
        }
        if (! $user->isSuperAdmin()) {
            // HR admins' own profiles are for a Super Admin to decide.
            $hrAdmins = User::withPermission('profile_changes.approve', $user->company_id)->reject(fn ($u) => $u->isSuperAdmin())->pluck('id');
            $query->whereNotIn('employee_id', Employee::whereIn('user_id', $hrAdmins)->select('id'));
        }

        return $query;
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
            'requests' => $requests, 'counts' => $counts, 'appeals' => $this->appeals(), 'allAcrossSelected' => $this->allAcrossSelected(),
        ]);
    }
}
