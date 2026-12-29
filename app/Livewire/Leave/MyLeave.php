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

    private function me(): ?Employee
    {
        return Employee::where('user_id', auth()->id())->first();
    }

    #[RequiresPermission('my_leave.create')]
    public function apply(): void
    {
        $this->reset('typeId', 'from', 'to', 'half', 'reason', 'file');
        $this->resetErrorBag();
        $this->applying = true;
    }

    public function close(): void
    {
        $this->applying = false;
    }

    public function updatedFrom(): void
    {
        if ($this->to === '' || $this->to < $this->from) {
            $this->to = $this->from;
        }
    }

    #[RequiresPermission('my_leave.create')]
    public function submit(LeaveRequests $requests): void
    {
        $me = $this->me();
        abort_unless($me !== null, 403);
        $this->validate([
            'typeId' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['required', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ], [], ['typeId' => 'leave type', 'from' => 'start date', 'to' => 'end date']);

        $requests->submit($me, [
            'type' => $this->typeId, 'from' => $this->from, 'to' => $this->to, 'half' => $this->half, 'reason' => trim($this->reason),
            'path' => $this->file?->store('leave-evidence', 'local'), 'file' => $this->file?->getClientOriginalName(),
        ]);
        $this->applying = false;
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
            $approver = collect(ApprovalChain::for($me, 'leave_requests'))->first()['user'] ?? null;
            if ($this->applying && $this->typeId && $this->from && $this->to) {
                $preview = app(LeaveRequests::class)->preview($me, $this->typeId, $this->from, $this->to, $this->half, $this->file !== null);
            }
        }

        return view('livewire.leave.my-leave', [
            'me' => $me, 'plan' => $plan, 'cards' => $cards, 'preview' => $preview, 'approver' => $approver,
            'requests' => $me ? LeaveRequest::with('type')->where('employee_id', $me->id)->orderByRaw("case when status in ('pending', 'cancel_pending') then 0 else 1 end")->latest('start_date')->get() : collect(),
        ]);
    }
}
