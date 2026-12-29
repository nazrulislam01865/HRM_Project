<?php

namespace App\Livewire\Leave;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveEnrollment;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePlan;
use App\Models\LeaveType;
use App\Services\Leave\Entitlements;
use App\Services\Leave\Ledger;
use App\Services\Leave\PlanResolver;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** LA-06: one employee's plan, balances and ledger, with an HR override of the plan. */
class Balances extends Component
{
    #[Url]
    public ?int $employee = null;

    #[Url]
    public ?int $year = null;

    public ?int $planId = null;

    public string $reason = '';

    private function selected(): ?Employee
    {
        if (! $this->employee) {
            return null;
        }
        $employee = Employee::findOrFail($this->employee);
        abort_unless(Access::reaches(auth()->user(), $employee, 'leave_balances'), 403);

        return $employee;
    }

    #[RequiresPermission('leave_setup.update')]
    public function override(): void
    {
        $employee = $this->selected();
        abort_unless($employee !== null && $employee->user_id !== auth()->id(), 403);
        $this->validate([
            'planId' => ['required', Rule::exists('leave_plans', 'id')->where('company_id', $employee->company_id)],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['planId' => 'plan']);
        LeaveEnrollment::updateOrCreate(['employee_id' => $employee->id], ['leave_plan_id' => $this->planId, 'reason' => $this->reason, 'created_by' => auth()->id()]);
        AuditLog::record('Leave plan overridden', 'Leave balance', $employee->employee_code.' '.$employee->display_name, ['reason' => $this->reason]);
        app(Entitlements::class)->run(only: $employee);
        $this->reset('planId', 'reason');
        session()->flash('status', 'Plan changed. Days already granted stay; correct them with an adjustment if needed.');
    }

    public function render()
    {
        $employee = $this->selected();
        $year = $this->year ?: today()->year;
        $balances = [];
        $entries = collect();
        $plan = null;
        if ($employee) {
            app(Entitlements::class)->run(only: $employee);
            $plan = app(PlanResolver::class)->planFor($employee);
            $entries = LeaveLedgerEntry::with('type')->where('employee_id', $employee->id)->where('year', $year)->latest('id')->get();
            $types = LeaveType::whereIn('id', $entries->pluck('leave_type_id')->merge($plan?->rules()->pluck('leave_type_id') ?? []))->orderBy('name')->get();
            foreach ($types as $type) {
                $balances[] = ['type' => $type] + app(Ledger::class)->balance($employee->id, $type->id, $year);
            }
        }

        return view('livewire.leave.balances', [
            'people' => Access::limit(Employee::query(), auth()->user(), 'leave_balances')->orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'selected' => $employee, 'plan' => $plan, 'balances' => $balances, 'entries' => $entries, 'shownYear' => $year,
            'plans' => LeavePlan::where('status', 'active')->orderBy('name')->get(),
        ]);
    }
}
