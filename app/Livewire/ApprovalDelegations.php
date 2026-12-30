<?php

namespace App\Livewire;

use App\Models\ApprovalDelegation;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\SlaEvent;
use App\Models\User;
use App\Services\Leave\Notify;
use App\Support\ApprovalChain;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Who covers for an approver while they are away. A delegate gets that workflow's permissions for the dates only. */
class ApprovalDelegations extends Component
{
    public bool $panel = false;

    public ?int $editingId = null;

    public ?int $approverId = null;

    public ?int $delegateId = null;

    public string $startsOn = '';

    public string $endsOn = '';

    public string $scope = 'all';

    public bool $syncLeave = false;

    public bool $notify = true;

    public function mount(): void
    {
        $this->fillNew();
    }

    /** An empty rule, ready on the right of the page. */
    private function fillNew(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->approverId = null;
        $this->delegateId = null;
        $this->startsOn = today()->toDateString();
        $this->endsOn = today()->addDays(7)->toDateString();
        $this->scope = 'all';
        $this->syncLeave = false;
        $this->notify = true;
    }

    #[RequiresPermission('delegations.create')]
    public function newRule(): void
    {
        $this->fillNew();
        $this->panel = true;
    }

    #[RequiresPermission('delegations.create', 'delegations.update')]
    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $d = $id ? ApprovalDelegation::findOrFail($id) : null;
        abort_unless($d ? auth()->user()->can('delegations.update') : auth()->user()->can('delegations.create'), 403);
        $this->editingId = $d?->id;
        $this->approverId = $d?->approver_id;
        $this->delegateId = $d?->delegate_id;
        $this->startsOn = $d?->starts_on->toDateString() ?? today()->toDateString();
        $this->endsOn = $d?->ends_on?->toDateString() ?? today()->addDays(7)->toDateString();
        $this->scope = $d?->scope ?? 'all';
        $this->syncLeave = $d?->sync_leave ?? false;
        $this->notify = $d?->notify ?? true;
        $this->panel = true;
    }

    public function close(): void
    {
        $this->panel = false;
        $this->fillNew();
    }

    #[RequiresPermission('delegations.create', 'delegations.update')]
    public function save(): void
    {
        $me = auth()->user();
        $d = $this->editingId ? ApprovalDelegation::findOrFail($this->editingId) : null;
        abort_unless($d ? $me->can('delegations.update') : $me->can('delegations.create'), 403);
        $user = Rule::exists('users', 'id')->where('company_id', $me->company_id)->where('is_active', true);
        $this->validate([
            'approverId' => ['required', $user, function ($a, $v, $fail) {
                if ($v && User::find($v)?->isSuperAdmin()) {
                    $fail('Super Admin decisions cannot be delegated.');
                }
            }],
            'delegateId' => ['required', $user, 'different:approverId'],
            // One that follows leave takes its dates from each approved leave.
            'startsOn' => ['exclude_if:syncLeave,true', 'required', 'date'],
            'endsOn' => ['exclude_if:syncLeave,true', 'required', 'date', 'after_or_equal:startsOn', 'before_or_equal:'.today()->addYear()->toDateString()],
            'scope' => ['required', Rule::in(['all', ...array_keys(array_filter(config('approvals.workflows'), fn ($w) => $w['delegable']))])],
        ], ['delegateId.different' => 'The delegate must be a different person.', 'endsOn.before_or_equal' => 'A delegation can last up to one year.'],
            ['approverId' => 'approver', 'delegateId' => 'delegate', 'startsOn' => 'start date', 'endsOn' => 'end date']);

        $previous = $d && $d->is_active && $d->notify ? $d->delegate_id : null;
        $data = ['approver_id' => $this->approverId, 'delegate_id' => $this->delegateId, 'starts_on' => $this->syncLeave ? today() : $this->startsOn, 'ends_on' => $this->syncLeave ? null : $this->endsOn,
            'scope' => $this->scope, 'sync_leave' => $this->syncLeave, 'notify' => $this->notify, 'is_active' => true];
        $d ? $d->update($data) : $d = ApprovalDelegation::create($data + ['created_by' => $me->id]);
        $d->load('approver', 'delegate');
        User::$accessVersion++;
        AuditLog::record($this->editingId ? 'Delegation updated' : 'Delegation created', 'User', $d->approver->email, [
            'delegate' => $d->delegate->name, 'dates' => $this->when($d), 'scope' => $this->scopeLabel($d->scope)]);
        if ($previous && $previous !== $d->delegate_id) {
            $this->tell($previous, 'Cover no longer needed', "You are no longer covering for {$d->approver->name}.");
        }
        if ($d->notify) {
            $title = $previous === $d->delegate_id ? 'Your cover has changed' : 'You are covering for '.$d->approver->name;
            $this->tell($d->delegate_id, $title, ($previous === $d->delegate_id ? $d->approver->name.': ' : '').$this->scopeLabel($d->scope).', '.$this->when($d).'.');
        }
        session()->flash('status', 'Delegation saved.');
        $this->panel = false;
        $this->fillNew();
    }

    #[RequiresPermission('delegations.update')]
    public function toggle(int $id): void
    {
        $d = ApprovalDelegation::with(['approver', 'delegate'])->findOrFail($id);
        $d->update(['is_active' => ! $d->is_active]);
        User::$accessVersion++;
        AuditLog::record($d->is_active ? 'Delegation switched on' : 'Delegation switched off', 'User', $d->approver->email);
        if ($d->notify) {
            $d->is_active
                ? $this->tell($d->delegate_id, 'You are covering for '.$d->approver->name, $this->scopeLabel($d->scope).', '.$this->when($d).'.')
                : $this->tell($d->delegate_id, 'Cover no longer needed', "You are no longer covering for {$d->approver->name}.");
        }
        session()->flash('status', $d->is_active ? 'Delegation switched on.' : 'Delegation switched off.');
    }

    private function tell(int $userId, string $title, string $body): void
    {
        if ($userId !== auth()->id()) {
            Notify::user($userId, $title, $body, route('approvals'));
        }
    }

    /** Who it goes to if the delegate is away too: the approver's Department Head, else HR. */
    private function fallbackTo($users): ?string
    {
        if (! $this->approverId) {
            return null;
        }
        $approver = $users->firstWhere('id', $this->approverId);
        $employee = $approver ? Employee::where('user_id', $approver->id)->first() : null;
        $chain = $employee ? collect(ApprovalChain::for($employee, 'profile_changes')) : collect();
        $next = $chain->first(fn ($s) => in_array($s['role'], ['hod', 'backup_hod', 'hr'], true) && $s['user'] && $s['user']->id !== $this->delegateId);

        return $next ? $next['user']->name.' ('.$next['label'].')' : null;
    }

    private function when(ApprovalDelegation $d): string
    {
        return $d->sync_leave ? 'whenever they are on approved leave' : $d->starts_on->format('d M Y').' to '.$d->ends_on->format('d M Y');
    }

    public function scopeLabel(string $scope): string
    {
        return $scope === 'all' ? 'All approvals' : (config("approvals.workflows.$scope.label") ?? $scope);
    }

    public function render()
    {
        $all = ApprovalDelegation::with(['approver', 'delegate'])->orderByDesc('starts_on')->get();
        $users = User::where('company_id', auth()->user()->company_id)->where('is_active', true)->orderBy('name')->get();
        $approvers = $users->filter(fn ($u) => ! $u->isSuperAdmin() && collect(config('approvals.workflows'))->contains(fn ($w) => $w['delegable'] && $w['keys'] && $u->hasPermission($w['keys'][1] ?? $w['keys'][0])))->values();
        $preview = null;
        if ($this->panel && $this->approverId && $this->delegateId) {
            $delegate = $users->firstWhere('id', $this->delegateId);
            $away = $delegate ? ApprovalChain::isAway($delegate) : false;
            $preview = $away ? $delegate->name.' is also away with cover set up, so it goes on to the Department Head, then the backup, then HR.'
                : 'If '.($delegate?->name ?? 'the delegate').' is also away, it goes on to the Department Head, then the backup, then HR.';
        }

        return view('livewire.approval-delegations', [
            'people' => Employee::with(['position', 'department'])->whereNotNull('user_id')->get()->keyBy('user_id'),
            'fallbackTo' => $this->fallbackTo($users),
            'delegations' => $all,
            'stats' => [
                'out' => $all->filter(fn ($d) => $d->state() === 'active')->pluck('approver_id')->unique()->count(),
                'active' => $all->filter(fn ($d) => $d->state() === 'active')->count(),
                'scheduled' => $all->filter(fn ($d) => $d->state() === 'scheduled')->count(),
                'escalated' => SlaEvent::where('type', 'escalated')->where('created_at', '>=', now()->startOfMonth())->count(),
            ],
            'users' => $users,
            'approvers' => $approvers,
            'workflows' => array_filter(config('approvals.workflows'), fn ($w) => $w['delegable']),
            'preview' => $preview,
        ]);
    }
}
