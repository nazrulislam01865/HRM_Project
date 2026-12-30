<?php

namespace App\Livewire\Leave;

use App\Models\AuditLog;
use App\Models\BalanceAdjustment;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Services\ApprovalRouting;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** LA-12: HR asks for a credit or debit; another HR approver or a Super Admin approves it under My approvals. */
class Adjustments extends Component
{
    public ?int $employeeId = null;

    public ?int $typeId = null;

    public string $direction = 'add';

    public $days = '';

    public string $reason = '';

    #[RequiresPermission('balance_adjustments.create')]
    public function save(): void
    {
        $me = auth()->user();
        $this->validate([
            'employeeId' => ['required', 'integer'],
            'typeId' => ['required', Rule::exists('leave_types', 'id')->where('company_id', $me->company_id)],
            'direction' => ['required', 'in:add,deduct'],
            'days' => ['required', 'numeric', 'min:0.5', 'max:365', 'multiple_of:0.5'],
            'reason' => ['required', 'string', 'max:500'],
        ], [], ['employeeId' => 'employee', 'typeId' => 'leave type']);
        $employee = Employee::findOrFail($this->employeeId);
        abort_unless(Access::reaches($me, $employee, 'balance_adjustments') && $employee->user_id !== $me->id, 403, 'You cannot adjust your own balance.');

        DB::transaction(function () use ($me, $employee) {
            $a = BalanceAdjustment::create(['employee_id' => $employee->id, 'leave_type_id' => $this->typeId, 'year' => today()->year,
                'days' => $this->direction === 'add' ? (float) $this->days : -(float) $this->days, 'reason' => trim($this->reason), 'status' => 'pending', 'maker_id' => $me->id]);
            // The person who asks is never the one who approves.
            if (! app(ApprovalRouting::class)->assign('balance_adjustments', $a->id, $employee)) {
                throw ValidationException::withMessages(['employeeId' => 'Nobody else can approve this. Add a second HR approver or Super Admin.']);
            }
            AuditLog::record('Balance adjustment requested', 'Leave balance', $employee->employee_code.' '.$employee->display_name, ['days' => $a->days, 'reason' => $a->reason]);
        });
        $this->reset('employeeId', 'typeId', 'days', 'reason');
        session()->flash('status', 'Sent for approval. The balance changes when it is approved.');
    }

    public function render()
    {
        $people = Access::limit(Employee::query(), auth()->user(), 'balance_adjustments')->orderBy('display_name')->get(['id', 'display_name', 'employee_code', 'user_id']);

        return view('livewire.leave.adjustments', [
            'people' => $people->where('user_id', '!==', auth()->id()),
            'types' => LeaveType::where('is_active', true)->orderBy('name')->get(),
            'rows' => BalanceAdjustment::with('employee', 'type')->whereIn('employee_id', $people->pluck('id'))->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->limit(100)->get(),
        ]);
    }
}
