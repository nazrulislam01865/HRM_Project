<?php

namespace App\Livewire\Leave;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\Leave\Entitlements;
use App\Services\Leave\LeaveRequests;
use App\Services\Leave\Ledger;
use App\Services\Leave\PlanResolver;
use App\Support\ApprovalChain;
use App\Support\RequiresPermission;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** LA-08 and LA-09: the employee's balances, requests and the application form. */
class MyLeave extends Component
{
    use WithFileUploads;

    public bool $applying = false;

    public ?int $typeId = null;

    public string $from = '';

    public string $to = '';

    public bool $half = false;

    public string $reason = '';

    public $file = null;

    /** The draft, waiting or rejected request the form was opened from. */
    #[Url(as: 'from', except: null)]
    public ?int $sourceId = null;

    public function mount(): void
    {
        if (! auth()->user()->can('my_leave.create')) {
            $this->sourceId = null;

            return;
        }
        if ($this->sourceId) {
            $source = LeaveRequest::where('employee_id', $this->me()?->id)->whereIn('status', ['draft', 'pending', 'rejected'])->find($this->sourceId);
            $this->sourceId = $source?->id;
            if ($source) {
                [$this->typeId, $this->from, $this->to, $this->half, $this->reason] = [$source->leave_type_id, $source->start_date->toDateString(), $source->end_date->toDateString(), $source->half_day, (string) $source->reason];
                $this->applying = true;
            }
        } elseif (request()->boolean('apply')) {
            $this->applying = true;
        }
    }

    private function me(): ?Employee
    {
        return Employee::where('user_id', auth()->id())->first();
    }

    #[RequiresPermission('my_leave.create')]
    public function apply(): void
    {
        $this->reset('typeId', 'from', 'to', 'half', 'reason', 'file', 'sourceId');
        $this->resetErrorBag();
        $this->applying = true;
    }

    public function close(): void
    {
        $this->applying = false;
        $this->sourceId = null;
    }

    public function updatedFrom(): void
    {
        if ($this->to === '' || $this->to < $this->from) {
            $this->to = $this->from;
        }
    }

    #[RequiresPermission('my_leave.create')]
    public function saveDraft(LeaveRequests $requests): void
    {
        $source = $this->sourceId ? $this->own($this->sourceId) : null;
        $requests->draft($this->me() ?? abort(403), $this->form(), $source?->status === 'draft' ? $source : null);
        $this->close();
        session()->flash('status', 'Draft saved. Nothing is sent yet; continue it from My Requests.');
    }

    /** @return array{type: int, from: string, to: string, half: bool, reason: string, path: ?string, file: ?string} */
    private function form(): array
    {
        $this->validate([
            'typeId' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['required', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ], [], ['typeId' => 'leave type', 'from' => 'start date', 'to' => 'end date']);

        return ['type' => $this->typeId, 'from' => $this->from, 'to' => $this->to, 'half' => $this->half, 'reason' => trim($this->reason),
            'path' => $this->file?->store('leave-evidence', 'local') ?: null, 'file' => $this->file?->getClientOriginalName()];
    }

    #[RequiresPermission('my_leave.create')]
    public function submit(LeaveRequests $requests): void
    {
        $me = $this->me();
        abort_unless($me !== null, 403);
        $requests->submit($me, $this->form(), $this->sourceId ? $this->own($this->sourceId) : null);
        $this->close();
        session()->flash('status', 'Request sent. The days are held until it is decided.');
    }

    private function own(int $id): LeaveRequest
    {
        return LeaveRequest::where('employee_id', $this->me()?->id)->findOrFail($id);
    }

    public function withdraw(int $id, LeaveRequests $requests): void
    {
        $requests->withdraw($this->own($id));
        session()->flash('status', 'Request withdrawn. The held days are free again.');
    }

    public function cancel(int $id, LeaveRequests $requests): void
    {
        $requests->requestCancel($this->own($id));
        session()->flash('status', 'Cancellation sent for approval. The leave stays in place until then.');
    }

    public function render()
    {
        $me = $this->me();
        $cards = [];
        $plan = null;
        $preview = null;
        $approver = null;
        if ($me) {
            // A new joiner sees their days at once, without waiting for the nightly job.
            app(Entitlements::class)->run(only: $me);
            $plan = app(PlanResolver::class)->planFor($me);
            foreach ($plan?->rules()->with('type')->get() ?? [] as $rule) {
                $cards[] = ['rule' => $rule] + app(Ledger::class)->balance($me->id, $rule->leave_type_id, today()->year);
            }
            $approver = collect(ApprovalChain::for($me, 'leave'))->first()['user'] ?? null;
            if ($this->applying && $this->typeId && $this->from && $this->to) {
                $preview = app(LeaveRequests::class)->preview($me, $this->typeId, $this->from, $this->to, $this->half, $this->file !== null || ($this->sourceId && $this->own($this->sourceId)->attachment_path), $this->sourceId);
            }
        }

        return view('livewire.leave.my-leave', [
            'me' => $me, 'plan' => $plan, 'cards' => $cards, 'preview' => $preview, 'approver' => $approver,
            'requests' => $me ? LeaveRequest::with('type')->where('employee_id', $me->id)->where('status', '!=', 'draft')->orderByRaw("case when status in ('pending', 'cancel_pending') then 0 else 1 end")->latest('start_date')->get() : collect(),
        ]);
    }
}
