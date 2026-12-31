<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceViolation;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\ProcessRequest;
use App\Services\Attendance\Penalties;
use App\Services\Attendance\Periods;
use App\Services\Leave\Ledger;
use App\Services\ProcessRequests;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** LA-22: what the attendance rules propose, and HR's decision on each. */
class Violations extends Component
{
    use PicksMonth;

    #[Url]
    public string $status = '';

    public ?int $reviewId = null;

    public string $action = '';

    public $days = '';

    public $typeId = '';

    public string $note = '';

    private function mine(): Builder
    {
        return AttendanceViolation::with('employee.department', 'leaveType')->whereDate('month', $this->start())
            ->whereIn('employee_id', Access::limit(Employee::withArchived(), auth()->user(), 'attendance_violations')->select('employees.id'));
    }

    #[RequiresPermission('attendance_violations.create')]
    public function evaluate(Penalties $penalties): void
    {
        $start = $this->start();
        if ($start->isFuture()) {
            session()->flash('error', 'This month has not started yet.');

            return;
        }
        $waiting = $penalties->evaluate(auth()->user()->company_id, $start);
        session()->flash('status', $waiting ? "$waiting proposal(s) waiting for a decision." : 'Nothing to propose for this month.');
    }

    public function review(int $id): void
    {
        $v = $this->mine()->findOrFail($id);
        $this->resetErrorBag();
        [$this->reviewId, $this->action, $this->days, $this->typeId, $this->note] = [$v->id, $v->action, $v->days, $v->leave_type_id ?? '', ''];
    }

    public function close(): void
    {
        $this->reviewId = null;
    }

    #[RequiresPermission('attendance_violations.approve')]
    public function decide(int $id, bool $approve, Penalties $penalties): void
    {
        $v = $this->mine()->findOrFail($id);
        $actions = $v->days > 0 ? ['leave', 'payroll', 'warning'] : ['warning'];
        $this->validate([
            'action' => ['required', Rule::in($actions)],
            'days' => $approve && $this->action !== 'warning' ? ['required', 'numeric', 'min:0.5', 'multiple_of:0.5'] : [],
            'typeId' => $approve && $this->action === 'leave' ? ['required', Rule::exists('leave_types', 'id')->where('company_id', auth()->user()->company_id)] : [],
            'note' => ['required', 'string', 'max:1000'],
        ], ['note.required' => 'Write the reason for your decision.'], ['typeId' => 'leave type']);
        abort_if($v->employee->user_id === auth()->id(), 403, 'Nobody decides their own penalty.');
        $as = ['action' => $this->action, 'days' => (float) $this->days, 'leave_type_id' => (int) $this->typeId ?: null];
        if ($approve) {
            // HR's finding goes through its approval before anything is deducted.
            $penalties->ensurePostable($v, $as);
            $request = app(ProcessRequests::class)->submit('deduction', $v->reference().' '.AttendanceViolation::RULES[$v->rule].', '.$v->month->format('F Y').': '.AttendanceViolation::ACTIONS[$as['action']].($as['action'] === 'warning' ? '' : ' '.$as['days'].' day(s)'),
                $v->employee, ['as' => $as, 'dates' => $v->dates, 'note' => trim($this->note)], $v->id);
        } elseif (app(ProcessRequests::class)->waiting('deduction', $v->id)) {
            throw ValidationException::withMessages(['note' => 'This is waiting for approval. The approver decides it.']);
        } else {
            $penalties->decide($id, false, trim($this->note), auth()->user(), $as);
        }
        $this->reviewId = null;
        session()->flash('status', ! $approve ? 'Rejected. Nothing is deducted.' : ($request->status === 'approved' ? 'Posted.' : 'Sent for approval. It is posted once it is approved.'));
    }

    #[RequiresPermission('attendance_violations.approve')]
    public function reverse(int $id, Penalties $penalties): void
    {
        $this->mine()->findOrFail($id);
        $this->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Write the reason for your decision.']);
        $penalties->reverse($id, trim($this->note), auth()->user());
        $this->reviewId = null;
        session()->flash('status', 'Taken back.');
    }

    public function render()
    {
        $rows = $this->mine()->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->get();
        $reviewed = $this->reviewId ? $this->mine()->find($this->reviewId) : null;

        return view('livewire.attendance.violations', [
            'rows' => $rows, 'asked' => ProcessRequest::where('process', 'deduction')->where('status', 'pending')->pluck('subject_id')->all(), 'reviewed' => $reviewed, 'closed' => app(Periods::class)->isClosed(auth()->user()->company_id, $this->start()),
            'types' => $reviewed ? LeaveType::where('is_active', true)->orderBy('name')->pluck('name', 'id') : collect(),
            'left' => $reviewed && $this->action === 'leave' && $this->typeId ? app(Ledger::class)->balance($reviewed->employee_id, (int) $this->typeId, $reviewed->month->year)['available'] : null,
        ]);
    }
}
