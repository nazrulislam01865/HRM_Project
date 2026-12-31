<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\Employee;
use App\Services\ApprovalDecision;
use App\Services\ApprovalRouting;
use App\Services\SlaEngine;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every request on its way, within the scope of "Approval monitoring · View": who has it, what is overdue or on hold, and the tools to move it. */
class ApprovalMonitoring extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $module = '';

    #[Url(as: 'request')]
    public ?int $openId = null;

    public ?int $toUser = null;

    public string $reason = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'module'], true)) {
            $this->resetPage();
        }
    }

    /** The latest assignment of every request about the people this user may monitor. */
    private function visible(): Builder
    {
        $user = auth()->user();
        $people = Access::limit(Employee::withoutGlobalScope('archived'), $user, 'approval_monitoring');

        return ApprovalAssignment::query()->whereNotNull('process')
            ->whereIn('id', ApprovalAssignment::query()->selectRaw('max(id)')->groupBy('workflow', 'subject_id'))
            ->where(fn (Builder $q) => $q->whereIn('employee_id', $people->select('employees.id'))->when($user->scopeFor('approval_monitoring') === 'all', fn ($w) => $w->orWhereNull('employee_id')));
    }

    private function item(): ApprovalAssignment
    {
        return $this->visible()->with('employee', 'requester')->findOrFail($this->openId);
    }

    public function open(int $id): void
    {
        $this->openId = $id;
        $this->reset('toUser', 'reason');
        $this->resetValidation();
    }

    public function close(): void
    {
        $this->reset('openId', 'toUser', 'reason');
        $this->resetValidation();
    }

    private function why(): string
    {
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return trim($this->reason);
    }

    #[RequiresPermission('approval_monitoring.reassign')]
    public function reassign(ApprovalRouting $routing): void
    {
        $this->validate(['toUser' => ['required', 'integer']], [], ['toUser' => 'new approver']);
        $why = $this->why();
        $a = $this->item();
        $to = $routing->candidates($a)->firstWhere('id', $this->toUser);
        if (! $to) {
            $this->addError('toUser', 'This person cannot approve this request.');

            return;
        }
        $routing->reassign($a, $to, $why, auth()->user());
        $this->open($a->id);
        session()->flash('status', "Given to {$to->name}. They have been told.");
    }

    #[RequiresPermission('approval_monitoring.reassign')]
    public function escalate(ApprovalRouting $routing): void
    {
        $why = $this->why();
        $a = $this->item();
        $found = $routing->escalate($a, $why, auth()->user());
        $this->open($a->id);
        session()->flash($found ? 'status' : 'error', $found ? 'Escalated to '.$routing->label($a->fresh()).'.' : 'The escalation authority cannot decide it. The request is on hold: reassign it.');
    }

    /** A Super Administrator approves the current level in place of its approver. Later levels still have to approve. */
    #[RequiresPermission('approval_monitoring.override')]
    public function override(ApprovalRouting $routing): void
    {
        $why = $this->why();
        $a = $this->item();
        abort_unless($routing->mayOverride(auth()->user(), $a), 403);
        app(ApprovalDecision::class)->decide($a, true, $why, auth()->user(), override: true);
        $next = $routing->current($a->workflow, $a->subject_id);
        $this->close();
        session()->flash('status', $next ? 'This level is approved. The request is now with '.$routing->label($next).'.' : 'Approved. That was the last level.');
    }

    /** @return Collection<int, ApprovalAssignment> with state and waited (hours) on each */
    private function rows(SlaEngine $sla): Collection
    {
        $clock = $sla->clock(auth()->user()->company);

        return $this->visible()->with('employee', 'requester', 'decider')->latest('id')->limit(1000)->get()->each(function (ApprovalAssignment $a) use ($sla, $clock) {
            $a->state = $sla->state($a, $clock);
            $a->waited = $a->status === 'pending' ? $sla->hours($a, now(), $clock) : null;
        });
    }

    public function render(ApprovalRouting $routing, SlaEngine $sla)
    {
        $all = $this->rows($sla);
        $rows = $all->when($this->status !== '', fn ($r) => $r->where('state', $this->status))
            ->when($this->module !== '', fn ($r) => $r->filter(fn ($a) => config("approvals.processes.{$a->process}.module") === $this->module))->values();
        $page = $this->getPage();
        $items = $rows->forPage($page, 20)->values();
        $item = $this->openId ? $all->firstWhere('id', $this->openId) : null;
        $me = auth()->user();
        $manages = $item && $me->can('approval_monitoring.reassign') && $routing->mayManage($me, $item);

        return view('livewire.approval-monitoring', [
            'counts' => ['pending' => $all->whereIn('state', ['pending', 'clarification'])->count(), 'overdue' => $all->where('state', 'overdue')->count(), 'blocked' => $all->where('state', 'blocked')->count(), 'approved' => $all->where('state', 'approved')->count()],
            'rows' => new LengthAwarePaginator($items, $rows->count(), 20, $page, ['path' => route('approval-monitoring')]),
            'cards' => $items->when($item, fn ($i) => $i->push($item))->groupBy('workflow')->map(fn ($g, $w) => app(ApprovalDecision::class)->cards($w, $g->pluck('subject_id')->unique()->all())),
            'modules' => collect(config('approvals.processes'))->pluck('module')->unique()->values(), 'routing' => $routing,
            'item' => $item, 'manages' => $manages, 'overrides' => $item && $routing->mayOverride($me, $item) && ! $item->waitsForInfo(),
            'candidates' => $manages ? $routing->candidates($item) : collect(), 'trail' => $item ? $routing->trail($item->workflow, $item->subject_id)->load('requester') : null,
        ]);
    }
}
