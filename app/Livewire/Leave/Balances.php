<?php

namespace App\Livewire\Leave;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveEnrollment;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePlan;
use App\Models\LeaveType;
use App\Services\Leave\BalanceHistory;
use App\Services\Leave\BalanceSheet;
use App\Services\Leave\Entitlements;
use App\Services\Leave\Ledger;
use App\Services\Leave\PlanResolver;
use App\Support\Access;
use App\Support\Csv;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** LA-06: one employee's plan, balances and ledger, with an HR override of the plan. */
class Balances extends Component
{
    #[Url]
    public ?int $employee = null;

    #[Url]
    public ?int $year = null;

    /** Leave type whose history is shown; empty = all. */
    #[Url]
    public ?int $type = null;

    public ?int $planId = null;

    public string $reason = '';

    /** The year box has to show a value that is really selected. */
    public function mount(): void
    {
        $this->year ??= today()->year;
    }

    private function selected(): ?Employee
    {
        if (! $this->employee) {
            return null;
        }
        $employee = Employee::findOrFail($this->employee);
        abort_unless(Access::reaches(auth()->user(), $employee, 'leave_balances'), 403);

        return $employee;
    }

    #[RequiresPermission('leave_plans.publish')]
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

    /** Every balance of the chosen year, for the people $user can see. */
    #[RequiresPermission('leave_balances.export')]
    public function export(): StreamedResponse
    {
        $year = $this->year ?: today()->year;
        $people = Access::limit(Employee::query(), auth()->user(), 'leave_balances')->with('department')->orderBy('display_name')->get();
        $rows = app(BalanceSheet::class)->rows($people, $year);
        AuditLog::record('Leave balances exported', 'Report', 'Leave balances '.$year, ['rows' => $rows->count()]);

        return Csv::download('leave-balances-'.$year, BalanceSheet::HEADINGS, $rows);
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
            $unlimited = $plan?->rules()->whereNull('annual_days')->pluck('leave_type_id')->all() ?? [];
            foreach ($types as $type) {
                $balances[] = ['type' => $type, 'unlimited' => in_array($type->id, $unlimited)] + app(Ledger::class)->balance($employee->id, $type->id, $year);
            }
        }

        return view('livewire.leave.balances', [
            'people' => Access::limit(Employee::query(), auth()->user(), 'leave_balances')->orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'selected' => $employee, 'plan' => $plan, 'balances' => $balances, 'entries' => $entries, 'shownYear' => $year,
            'history' => app(BalanceHistory::class)->items($entries)->when($this->type, fn ($items) => $items->where('type_id', $this->type)->values()),
            'unlimited' => collect($balances)->where('unlimited', true)->pluck('type.id')->all(),
            'plans' => LeavePlan::where('status', 'active')->orderBy('name')->get(),
        ]);
    }
}
