<?php

namespace App\Livewire;

use App\Models\ApprovalDelegation;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Services\Leave\Notify;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Who decides for an approver while they are away. It gives no access: a delegate must already be allowed to approve the
 * same processes. Everyone arranges their own cover; whoever manages delegation can do it for others.
 */
class ApprovalDelegations extends Component
{
    #[Url(as: 'from', except: '')]
    public string $origin = '';

    public bool $panel = false;

    public ?int $editingId = null;

    public string $approverId = '';

    public string $delegateId = '';

    public string $startsOn = '';

    public string $endsOn = '';

    /** Empty = every process. */
    public array $processes = [];

    public string $reason = '';

    public bool $syncLeave = false;

    /** @var array<int, Collection<int, Employee>> direct reports per approver */
    private array $teams = [];

    public function mount(): void
    {
        abort_unless($this->managesOthers() || auth()->user()->can('delegations.view') || $this->approves(auth()->user()) !== [], 403);
    }

    private function managesOthers(): bool
    {
        return auth()->user()->can('delegations.create');
    }

    /** @return array<int, string> processes this person may approve */
    private function approves(User $user): array
    {
        return array_keys(array_filter(config('approvals.processes'), fn ($p) => $user->may($p['item'].'.approve')));
    }

    /**
     * Processes the delegate could not decide: without the permission, or without a scope that reaches the approver's team.
     *
     * @param  array<int, string>  $wanted
     * @return array<int, string>
     */
    private function lacking(User $from, User $to, array $wanted): array
    {
        $this->teams[$from->id] ??= Employee::whereIn('reporting_manager_id', Employee::where('user_id', $from->id)->select('id'))->get();
        $may = fn (string $process) => $to->may(config("approvals.processes.$process.item").'.approve')
            && $this->teams[$from->id]->every(fn (Employee $e) => $e->user_id === $to->id || $to->may(config("approvals.processes.$process.item").'.approve', $e));

        return array_values(array_filter($wanted, fn ($p) => ! $may($p)));
    }

    private function delegation(int $id): ApprovalDelegation
    {
        $d = ApprovalDelegation::with('approver', 'delegate')->findOrFail($id);
        abort_unless($d->approver_id === auth()->id() || auth()->user()->can('delegations.update'), 403);

        return $d;
    }

    public function open(?int $id = null): void
    {
        $d = $id ? $this->delegation($id) : null;
        $this->resetValidation();
        $this->editingId = $d?->id;
        $this->approverId = (string) ($d->approver_id ?? auth()->id());
        $this->delegateId = (string) ($d->delegate_id ?? '');
        $this->startsOn = $d?->starts_on->toDateString() ?? today()->toDateString();
        $this->endsOn = $d?->ends_on?->toDateString() ?? today()->addDays(7)->toDateString();
        $this->processes = $d->processes ?? [];
        $this->reason = (string) ($d->reason ?? '');
        $this->syncLeave = $d->sync_leave ?? false;
        $this->panel = true;
    }

    public function close(): void
    {
        $this->panel = false;
    }

    public function save(ApprovalRouting $routing): void
    {
        $me = auth()->user();
        $d = $this->editingId ? $this->delegation($this->editingId) : null;
        abort_unless($this->managesOthers() || (int) $this->approverId === $me->id, 403, 'You can only delegate your own approvals.');
        $user = Rule::exists('users', 'id')->where('company_id', $me->company_id)->where('is_active', true);
        $this->validate([
            'approverId' => ['required', $user], 'delegateId' => ['required', $user, 'different:approverId'],
            // One that follows leave takes its dates from each approved leave.
            'startsOn' => ['exclude_if:syncLeave,true', 'required', 'date'],
            'endsOn' => ['exclude_if:syncLeave,true', 'required', 'date', 'after_or_equal:startsOn', 'after_or_equal:today'],
            'processes.*' => [Rule::in(array_keys(config('approvals.processes')))],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['delegateId.different' => 'The delegate must be a different person.'], ['approverId' => 'approver', 'delegateId' => 'delegate', 'startsOn' => 'start date', 'endsOn' => 'end date']);
        [$from, $to] = [User::findOrFail((int) $this->approverId), User::findOrFail((int) $this->delegateId)];
        $wanted = $this->processes ?: $this->approves($from);
        $lacking = $this->lacking($from, $to, $wanted);
        if (! $wanted || $lacking) {
            $this->addError('delegateId', $wanted ? $to->name.' may not approve this for the team of '.$from->name.': '.implode(', ', array_map(fn ($p) => config("approvals.processes.$p.label"), $lacking)).'.' : $from->name.' approves nothing that could be delegated.');

            return;
        }
        if ($this->overlaps($from->id, $wanted)) {
            $this->addError('startsOn', 'Another delegation already covers some of these processes in these dates.');

            return;
        }
        $data = ['approver_id' => $from->id, 'delegate_id' => $to->id, 'starts_on' => $this->syncLeave ? today() : $this->startsOn, 'ends_on' => $this->syncLeave ? null : $this->endsOn,
            'processes' => $this->processes ? array_values($this->processes) : null, 'reason' => trim($this->reason), 'sync_leave' => $this->syncLeave, 'is_active' => true];
        $d ? $d->update($data) : $d = ApprovalDelegation::create($data + ['created_by' => $me->id]);
        AuditLog::record($this->editingId ? 'Delegation updated' : 'Delegation created', 'User', $from->email, ['delegate' => $to->name, 'dates' => self::when($d), 'processes' => self::covered($d), 'reason' => $d->reason]);
        if ($to->id !== $me->id) {
            Notify::user($to->id, 'You are covering for '.$from->name, self::covered($d).', '.self::when($d).'.', route('approvals'));
        }
        $routing->reassignPending(because: 'a delegate is available', companyId: $me->company_id);
        $this->panel = false;
        session()->flash('status', 'Delegation saved.');
    }

    /** Two delegations of one person never cover the same process on the same day. */
    private function overlaps(int $approverId, array $wanted): bool
    {
        return ApprovalDelegation::where('approver_id', $approverId)->where('is_active', true)->when($this->editingId, fn ($q) => $q->whereKeyNot($this->editingId))->get()
            ->contains(fn ($d) => ($d->processes === null || array_intersect($d->processes, $wanted))
                && ($d->sync_leave || $this->syncLeave ? $d->sync_leave === $this->syncLeave : $d->starts_on->toDateString() <= $this->endsOn && $d->ends_on->toDateString() >= $this->startsOn));
    }

    public function revoke(int $id): void
    {
        $d = $this->delegation($id);
        $d->update(['is_active' => false]);
        AuditLog::record('Delegation revoked', 'User', $d->approver->email, ['delegate' => $d->delegate->name]);
        if ($d->delegate_id !== auth()->id()) {
            Notify::user($d->delegate_id, 'Cover no longer needed', "You are no longer covering for {$d->approver->name}.", route('approvals'));
        }
        session()->flash('status', 'Delegation revoked.');
    }

    public static function when(ApprovalDelegation $d): string
    {
        return $d->sync_leave ? 'whenever they are on approved leave' : $d->starts_on->format('d M Y').' to '.$d->ends_on->format('d M Y');
    }

    public static function covered(ApprovalDelegation $d): string
    {
        return $d->processes === null ? 'All processes' : implode(', ', array_map(fn ($p) => config("approvals.processes.$p.label") ?? $p, $d->processes));
    }

    public function render()
    {
        $me = auth()->user();
        $users = $this->panel ? User::where('company_id', $me->company_id)->where('is_active', true)->orderBy('name')->get() : collect();
        $approver = $users->firstWhere('id', (int) $this->approverId);
        $mine = $approver ? $this->approves($approver) : [];
        $wanted = $this->processes ?: $mine;

        return view('livewire.approval-delegations', [
            'delegations' => ApprovalDelegation::with(['approver', 'delegate'])->when(! $me->can('delegations.view'), fn ($q) => $q->where(fn ($w) => $w->where('approver_id', $me->id)->orWhere('delegate_id', $me->id)))->orderByDesc('starts_on')->latest('id')->get(),
            'managesOthers' => $this->managesOthers(), 'mayEdit' => $me->can('delegations.update'), 'me' => $me,
            'approvers' => $this->managesOthers() ? $users->filter(fn ($u) => $this->approves($u) !== []) : $users->where('id', $me->id),
            // Only people who may approve the same things are offered.
            'delegates' => $wanted ? $users->filter(fn ($u) => $u->id !== $approver->id && ! $this->lacking($approver, $u, $wanted)) : collect(), 'choices' => $mine,
        ]);
    }
}
