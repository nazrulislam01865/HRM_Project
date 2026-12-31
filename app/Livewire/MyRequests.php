<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\ProcessRequest;
use App\Models\WfhRequest;
use App\Services\ApprovalDecision;
use App\Services\ApprovalRouting;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\WfhRequests;
use App\Services\Leave\LeaveRequests;
use App\Services\ProcessRequests;
use App\Services\SlaEngine;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

/** What the signed-in person sent: where each request is now, questions to answer, drafts, and what they can still do with it. */
class MyRequests extends Component
{
    #[Url(except: '')]
    public string $status = '';

    #[Url(as: 'new', except: false)]
    public bool $choosing = false;

    /** @var array<int, string> assignment id => answer, or reason to withdraw */
    public array $reply = [];

    /** Processes a person starts from a screen of their own. The others start where the record is (a plan, a month, a profile). */
    private const START = ['leave' => ['leave.mine', ['apply' => 1]], 'attendance_correction' => ['attendance.history', []], 'attendance_regularization' => ['attendance.wfh', []], 'personal_change' => ['employees.edit', []],
        'onboarding' => ['employees.create', []], 'balance_adjustment' => ['leave.adjustments', []], 'deduction' => ['attendance.violations', []], 'closing' => ['attendance.closing', []], 'payroll' => ['attendance.payroll', []]];

    public function toggleNew(): void
    {
        $this->choosing = ! $this->choosing;
    }

    /** Answer the approver's question; the request then goes through its approval again. */
    public function resubmit(int $id, ApprovalRouting $routing): void
    {
        $a = ApprovalAssignment::where('requester_id', auth()->id())->findOrFail($id);
        if (($text = $this->text($id, 'Write your answer first.')) === null) {
            return;
        }
        $routing->resubmit($a, $text, auth()->user());
        session()->flash('status', 'Sent again. The approval starts from the first level.');
    }

    public function withdraw(int $id, ApprovalRouting $routing): void
    {
        $a = ApprovalAssignment::where('requester_id', auth()->id())->where('status', 'pending')->findOrFail($id);
        if (($why = $this->text($id, 'Write why you withdraw it.')) === null) {
            return;
        }
        $subject = $this->subject($a);
        match (true) {
            $subject instanceof LeaveRequest => $subject->status === 'cancel_pending' ? app(LeaveRequests::class)->keep($subject, $why) : app(LeaveRequests::class)->withdraw($subject, $why),
            $subject instanceof AttendanceCorrection => app(Corrections::class)->withdraw($subject, $why),
            $subject instanceof WfhRequest => app(WfhRequests::class)->withdraw($subject, $why),
            $subject instanceof ProcessRequest => app(ProcessRequests::class)->withdraw($subject, $why),
            default => abort(409, 'This request cannot be withdrawn.'),
        };
        session()->flash('status', 'Request withdrawn.');
    }

    public function deleteDraft(int $id): void
    {
        LeaveRequest::where('status', 'draft')->whereHas('employee', fn ($q) => $q->where('user_id', auth()->id()))->findOrFail($id)->delete();
        session()->flash('status', 'Draft deleted.');
    }

    private function text(int $id, string $missing): ?string
    {
        $text = trim($this->reply[$id] ?? '');
        if ($text === '' || mb_strlen($text) > 1000) {
            $this->addError("reply.$id", $text === '' ? $missing : 'Use at most 1000 characters.');

            return null;
        }
        unset($this->reply[$id]);
        $this->resetErrorBag();

        return $text;
    }

    private function subject(ApprovalAssignment $a): mixed
    {
        return config("approvals.workflows.{$a->workflow}.model")::withoutGlobalScopes()->find($a->subject_id);
    }

    /** @return Collection<int, object{rows: Collection, last: ApprovalAssignment, state: string, subject: mixed, withdraw: bool}> */
    private function requests(ApprovalRouting $routing, SlaEngine $sla): Collection
    {
        $clock = $sla->clock(auth()->user()->company);

        return ApprovalAssignment::where('requester_id', auth()->id())->whereNotNull('process')->latest('id')->limit(300)->get(['id', 'workflow', 'subject_id'])
            ->unique(fn ($a) => $a->workflow.$a->subject_id)->take(60)->map(function ($a) use ($routing, $sla, $clock) {
                $rows = $routing->trail($a->workflow, $a->subject_id)->load('requester', 'employee');
                $subject = $this->subject($a);

                return (object) ['rows' => $rows, 'last' => $rows->last(), 'state' => $sla->state($rows->last(), $clock), 'subject' => $subject,
                    'withdraw' => $rows->last()->status === 'pending' && in_array($a->workflow, ['leave_requests', 'attendance_corrections', 'wfh_requests', 'process_requests'], true)];
            })->filter(fn ($r) => $r->subject !== null)->values();
    }

    /** @return array<int, array{label: string, module: string, url: string}> */
    private function startable(?Employee $me): array
    {
        $user = auth()->user();
        $routing = app(ApprovalRouting::class);

        return collect(self::START)->filter(fn ($to, $key) => $user->may(config("approvals.processes.$key.item").'.'.config("approvals.processes.$key.submit")) && ($me || $key !== 'personal_change')
            && $routing->rule($user->company_id, $key)->mode !== 'disabled')
            ->map(fn ($to, $key) => ['label' => config("approvals.processes.$key.label"), 'module' => config("approvals.processes.$key.module"), 'url' => route($to[0], $key === 'personal_change' ? ['employee' => $me] : $to[1])])->values()->all();
    }

    public function render(ApprovalRouting $routing, SlaEngine $sla)
    {
        $me = Employee::where('user_id', auth()->id())->first();
        $requests = $this->requests($routing, $sla);

        return view('livewire.my-requests', [
            'requests' => $requests->when($this->status !== '', fn ($r) => $r->where('state', $this->status))->values(), 'routing' => $routing,
            'drafts' => $me && in_array($this->status, ['', 'draft'], true) ? LeaveRequest::with('type')->where('employee_id', $me->id)->where('status', 'draft')->latest('id')->get() : collect(),
            'cards' => $requests->groupBy('last.workflow')->map(fn ($g, $w) => app(ApprovalDecision::class)->cards($w, $g->pluck('last.subject_id')->all())),
            'startable' => $this->choosing ? $this->startable($me) : [],
        ]);
    }
}
