<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\Employee;
use App\Models\SlaPolicy;
use App\Models\User;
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

/** Every request on its way: who has it, how long, what is overdue or stuck, and the tools to get it moving again. */
class ApprovalMonitoring extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'waiting';

    #[Url]
    public string $workflow = '';

    #[Url]
    public string $search = '';

    public ?int $openId = null;

    /** reassign, approve or reject */
    public string $action = '';

    public ?int $toUser = null;

    public string $reason = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'workflow', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['waiting', 'overdue', 'blocked', 'decided'], true) ? $tab : 'waiting';
        $this->resetPage();
    }

    /** Assignments of the workflows and employees this user may see. */
    private function visible(): Builder
    {
        $user = auth()->user();
        $workflows = array_filter(array_keys(config('approvals.workflows')), fn ($w) => config("approvals.workflows.$w.employee_column") && $user->hasPermission($w.'.view'));

        return ApprovalAssignment::query()->where(function (Builder $q) use ($user, $workflows) {
            $q->whereRaw('1 = 0');
            foreach ($workflows as $workflow) {
                $q->orWhere(fn ($w) => $w->where('workflow', $workflow)->whereIn('employee_id', Access::limit(Employee::withoutGlobalScope('archived'), $user, $workflow)->select('employees.id')));
            }
        });
    }

    private function item(): ApprovalAssignment
    {
        return $this->visible()->with('employee')->where('status', 'pending')->findOrFail($this->openId);
    }

    public function open(int $id, string $action): void
    {
        abort_unless(in_array($action, ['reassign', 'approve', 'reject'], true), 422);
        $this->reset('toUser', 'reason');
        $this->resetValidation();
        [$this->openId, $this->action] = [$id, $action];
        abort_unless(app(ApprovalRouting::class)->mayManage(auth()->user(), $this->item(), $action === 'reassign' ? 'reassign' : 'override'), 403);
    }

    public function close(): void
    {
        $this->reset('openId', 'action', 'toUser', 'reason');
    }

    #[RequiresPermission('approval_monitoring.reassign')]
    public function reassign(ApprovalRouting $routing): void
    {
        $this->validate(['toUser' => ['required', 'integer'], 'reason' => ['required', 'string', 'min:5', 'max:500']], [], ['toUser' => 'new approver']);
        $a = $this->item();
        $to = $routing->candidates($a)->firstWhere('id', $this->toUser);
        if (! $to) {
            $this->addError('toUser', 'This person cannot approve this request.');

            return;
        }
        $routing->reassign($a, $to, trim($this->reason), auth()->user());
        $this->close();
        session()->flash('status', "Given to {$to->name}. They have been told.");
    }

    #[RequiresPermission('approval_monitoring.override')]
    public function override(ApprovalRouting $routing): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        abort_unless(in_array($this->action, ['approve', 'reject'], true), 422);
        $a = $this->item();
        abort_unless($routing->mayOverride(auth()->user(), $a), 403);
        app(ApprovalDecision::class)->decide($a, $this->action === 'approve', trim($this->reason), auth()->user(), final: true);
        $done = $this->action === 'approve' ? 'Approved' : 'Rejected';
        $this->close();
        session()->flash('status', "$done. The employee has been told, and your reason is in the audit log.");
    }

    #[RequiresPermission('approval_monitoring.reassign')]
    public function remind(int $id, ApprovalRouting $routing): void
    {
        $this->openId = $id;
        $a = $this->item();
        $this->openId = null;
        abort_unless($routing->mayManage(auth()->user(), $a, 'reassign'), 403);
        $count = $routing->remind($a);
        session()->flash('status', $count ? 'Reminder sent to '.$count.' '.str('person')->plural($count).'.' : 'Nobody can decide this one. Reassign it.');
    }

    /** @return Collection<int, ApprovalAssignment> waiting requests with deciders, waited (hours) and overdue on each */
    private function waiting(): Collection
    {
        $company = auth()->user()->company;
        $settings = $company->approvalSettings();
        $limits = SlaPolicy::where('is_active', true)->get()->groupBy('workflow')->map->min('threshold_hours');
        $routing = app(ApprovalRouting::class);
        $sla = app(SlaEngine::class);

        return $this->visible()->with('employee', 'approver')->where('status', 'pending')->oldest()->get()->each(function (ApprovalAssignment $a) use ($routing, $sla, $settings, $limits) {
            // Counted from the first step: the employee has been waiting since then.
            $since = $routing->trail($a->workflow, $a->subject_id)->first()?->created_at ?? $a->created_at;
            $a->setRelation('deciders', $routing->deciders($a));
            $a->waited = $sla->waitedHours($since, now(), (bool) $settings['skip_weekends'], (array) $settings['holidays']);
            $a->overdue = isset($limits[$a->workflow]) && $a->waited >= $limits[$a->workflow];
        });
    }

    public function render()
    {
        $waiting = $this->waiting();
        $counts = ['waiting' => $waiting->count(), 'overdue' => $waiting->where('overdue', true)->count(),
            'blocked' => $waiting->filter(fn ($a) => $a->deciders->isEmpty())->count(),
            'decided' => $this->visible()->whereIn('status', ['approved', 'rejected'])->where('decided_at', '>=', now()->subDays(30))->count()];

        $term = mb_strtolower(trim($this->search));
        $rows = match ($this->tab) {
            'overdue' => $waiting->where('overdue', true),
            'blocked' => $waiting->filter(fn ($a) => $a->deciders->isEmpty()),
            'decided' => $this->visible()->with('employee', 'decider', 'approver')->whereIn('status', ['approved', 'rejected'])->where('decided_at', '>=', now()->subDays(30))->latest('decided_at')->get(),
            default => $waiting,
        };
        $rows = $rows->when($this->workflow !== '', fn ($r) => $r->where('workflow', $this->workflow))
            ->when($term !== '', fn ($r) => $r->filter(fn ($a) => str_contains(mb_strtolower($a->employee?->display_name.' '.$a->employee?->employee_code), $term)))->values();
        $page = $this->getPage();
        $items = $rows->forPage($page, 20)->values();
        $decision = app(ApprovalDecision::class);
        $routing = app(ApprovalRouting::class);
        $item = $this->openId ? $this->item() : null;

        return view('livewire.approval-monitoring', [
            'counts' => $counts,
            'rows' => new LengthAwarePaginator($items, $rows->count(), 20, $page, ['path' => route('approval-monitoring')]),
            'cards' => $items->groupBy('workflow')->map(fn ($g, $w) => $decision->cards($w, $g->pluck('subject_id')->all())),
            'workflows' => collect(config('approvals.workflows'))->filter(fn ($d) => $d['employee_column'])->map->label,
            'routing' => $routing,
            'me' => auth()->user(),
            'item' => $item,
            'candidates' => $item && $this->action === 'reassign' ? $routing->candidates($item) : collect(),
        ]);
    }
}
