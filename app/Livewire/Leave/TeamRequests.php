<?php

namespace App\Livewire\Leave;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\ApprovalRouting;
use App\Services\Leave\LeaveRequests;
use App\Support\Access;
use Livewire\Attributes\Url;
use Livewire\Component;

/** LA-10: requests of the people in reach. Only the assigned approver gets the buttons. */
class TeamRequests extends Component
{
    #[Url]
    public string $status = 'all';

    /** @var array<int, string> */
    public array $note = [];

    public function decide(int $id, bool $approve): void
    {
        $service = app(LeaveRequests::class);
        $request = LeaveRequest::findOrFail($id);
        $assignment = $service->assignment($request);
        abort_unless($assignment && app(ApprovalRouting::class)->canDecide(auth()->user(), $assignment), 403, 'This request is not assigned to you, or it was already decided.');
        $note = trim($this->note[$id] ?? '');
        if (! $approve && $note === '') {
            $this->addError("note.$id", 'Say why, so the employee knows.');

            return;
        }
        $service->decide($id, $approve, $note, auth()->user());
        unset($this->note[$id]);
        session()->flash('status', $approve ? 'Approved.' : 'Rejected.');
    }

    public function render()
    {
        $user = auth()->user();
        $ids = Access::limit(Employee::query(), $user, 'leave_requests')->pluck('id')->diff(Employee::where('user_id', $user->id)->pluck('id'));
        $mine = app(ApprovalRouting::class)->waitingFor($user)->where('workflow', 'leave_requests')->pluck('subject_id');
        $requests = LeaveRequest::with('type', 'employee')
            ->where(fn ($q) => $q->whereIn('employee_id', $ids)->orWhereIn('id', $mine))
            ->when($this->status === 'pending', fn ($q) => $q->whereIn('status', ['pending', 'cancel_pending']))
            ->when(! in_array($this->status, ['pending', 'all'], true), fn ($q) => $q->where('status', $this->status))
            // Waiting requests first, so they are never cut off by the limit.
            ->orderByRaw("case when status in ('pending', 'cancel_pending') then 0 else 1 end")
            ->latest('start_date')->limit(200)->get();
        $service = app(LeaveRequests::class);

        return view('livewire.leave.team-requests', [
            'requests' => $requests, 'mine' => $mine,
            'private' => $requests->filter(fn ($r) => $service->maySeeEvidence($user, $r))->pluck('id'),
        ]);
    }
}
