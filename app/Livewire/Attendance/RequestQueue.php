<?php

namespace App\Livewire\Attendance;

use App\Models\Employee;
use App\Services\ApprovalRouting;
use App\Services\Attendance\RequestFlow;
use App\Support\Access;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Requests of the people in reach. Only the assigned approver gets the buttons. */
abstract class RequestQueue extends Component
{
    #[Url]
    public string $status = 'all';

    /** @var array<int, string> */
    public array $note = [];

    abstract protected function workflow(): string;

    abstract protected function service(): RequestFlow;

    abstract protected function title(): string;

    public function decide(int $id, bool $approve): void
    {
        $routing = app(ApprovalRouting::class);
        config('approvals.workflows.'.$this->workflow().'.model')::findOrFail($id);
        $assignment = $routing->current($this->workflow(), $id);
        abort_unless($assignment && $routing->canDecide(auth()->user(), $assignment), 403, 'This request is not assigned to you, or it was already decided.');
        $note = trim($this->note[$id] ?? '');
        if (! $approve && $note === '') {
            $this->addError("note.$id", 'Say why, so the employee knows.');

            return;
        }
        $this->service()->decide($id, $approve, $note, auth()->user());
        unset($this->note[$id]);
        session()->flash('status', $approve ? 'Approved.' : 'Rejected.');
    }

    public function render()
    {
        $user = auth()->user();
        $mine = app(ApprovalRouting::class)->waitingFor($user)->where('workflow', $this->workflow())->pluck('subject_id');
        $ids = Access::limit(Employee::query(), $user, $this->workflow())->pluck('id')->diff(Employee::where('user_id', $user->id)->pluck('id'));
        $requests = config('approvals.workflows.'.$this->workflow().'.model')::with('employee')
            ->where(fn ($q) => $q->whereIn('employee_id', $ids)->orWhereIn('id', $mine))
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->limit(200)->get();

        return view('livewire.attendance.request-queue', ['title' => $this->title(), 'requests' => $requests, 'mine' => $mine, 'cards' => $this->service()->cards($requests->pluck('id')->all())]);
    }
}
