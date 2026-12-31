<?php

namespace App\Livewire\Leave;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Services\Leave\LeaveRequests;
use App\Support\Access;
use App\Support\Csv;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        if ($note === '') {
            $this->addError("note.$id", 'Write the reason for your decision first.');

            return;
        }
        $service->decide($id, $approve, $note, auth()->user());
        unset($this->note[$id]);
        session()->flash('status', $approve ? 'Approved.' : 'Rejected.');
    }

    /** Requests of the people $user can see, waiting ones first, so they are never cut off by a limit. */
    private function requests(User $user, Collection $mine): Builder
    {
        $ids = Access::limit(Employee::query(), $user, 'leave_requests')->pluck('id')->diff(Employee::where('user_id', $user->id)->pluck('id'));

        return LeaveRequest::with('type', 'employee.department')->where('status', '!=', 'draft')
            ->where(fn ($q) => $q->whereIn('employee_id', $ids)->orWhereIn('id', $mine))
            ->when($this->status === 'pending', fn ($q) => $q->whereIn('status', ['pending', 'cancel_pending']))
            ->when(! in_array($this->status, ['pending', 'all'], true), fn ($q) => $q->where('status', $this->status))
            ->orderByRaw("case when status in ('pending', 'cancel_pending') then 0 else 1 end")
            ->latest('start_date');
    }

    /** The list as filtered, without the reasons: those can be private. */
    #[RequiresPermission('leave_requests.export')]
    public function export(): StreamedResponse
    {
        $rows = $this->requests(auth()->user(), collect())->get()->map(fn (LeaveRequest $r) => [$r->employee->employee_code, $r->employee->display_name, $r->employee->department?->name,
            $r->type->name, $r->start_date->toDateString(), $r->end_date->toDateString(), $r->days, LeaveRequest::STATUSES[$r->status], $r->created_at->toDateString(), $r->decided_at?->toDateString()]);
        AuditLog::record('Leave requests exported', 'Report', 'Leave requests', ['rows' => $rows->count(), 'status' => $this->status]);

        return Csv::download('leave-requests', ['ID', 'Name', 'Department', 'Leave type', 'From', 'To', 'Days', 'Status', 'Sent', 'Decided'], $rows);
    }

    public function render()
    {
        $user = auth()->user();
        $mine = app(ApprovalRouting::class)->waitingFor($user)->where('workflow', 'leave_requests')->pluck('subject_id');
        $requests = $this->requests($user, $mine)->limit(200)->get();
        $service = app(LeaveRequests::class);

        return view('livewire.leave.team-requests', [
            'requests' => $requests, 'mine' => $mine,
            'private' => $requests->filter(fn ($r) => $service->maySeeEvidence($user, $r))->pluck('id'),
        ]);
    }
}
