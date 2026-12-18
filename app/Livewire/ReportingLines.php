<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ReportingLineChange;
use App\Support\ApprovalChain;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Who each employee reports to: line manager, dotted-line manager, effective date, and the fallback approver preview. */
class ReportingLines extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'department', except: '')]
    public string $departmentFilter = '';

    #[Url(except: '')]
    public string $show = '';

    public ?int $editingId = null;

    /** Ticked employees (for assigning one manager to several people). */
    public array $selected = [];

    /** 'bulk' = one manager for the ticked people, 'pick' = choose an employee first. */
    public string $mode = '';

    public ?int $pickId = null;

    public ?int $primaryId = null;

    public ?int $secondaryId = null;

    public string $effectiveDate = '';

    public string $reason = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedDepartmentFilter(): void
    {
        $this->resetPage();
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    #[RequiresPermission('reporting_lines.update')]
    public function edit(int $id): void
    {
        $e = Employee::findOrFail($id);
        $this->editingId = $e->id;
        $this->primaryId = $e->reporting_manager_id;
        $this->secondaryId = $e->secondary_manager_id;
        $this->effectiveDate = today()->toDateString();
        $this->reason = '';
        $this->resetValidation();
    }

    public function close(): void
    {
        $this->editingId = null;
        $this->mode = '';
        $this->pickId = null;
    }

    public function selectPage(): void
    {
        $ids = $this->query()->forPage($this->getPage(), 15)->pluck('id')->map(fn ($i) => (string) $i)->all();
        $this->selected = array_diff($ids, $this->selected) === [] ? array_values(array_diff($this->selected, $ids)) : array_values(array_unique([...$this->selected, ...$ids]));
    }

    /** The "Assign Reporting Manager" button: the ticked people together, or pick one person. */
    #[RequiresPermission('reporting_lines.update')]
    public function assign(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->primaryId = null;
        $this->secondaryId = null;
        $this->effectiveDate = today()->toDateString();
        $this->reason = '';
        $this->pickId = null;
        $this->mode = $this->selected ? 'bulk' : 'pick';
    }

    public function updatedPickId($value): void
    {
        if ($value) {
            $this->edit((int) $value);
            $this->mode = '';
        }
    }

    #[RequiresPermission('reporting_lines.update')]
    public function saveBulk(): void
    {
        $companyId = auth()->user()->company_id;
        $this->validate([
            'primaryId' => ['required', Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'effectiveDate' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['primaryId.required' => 'Choose the manager.', 'effectiveDate.before_or_equal' => 'The effective date cannot be in the future.'], ['primaryId' => 'manager', 'effectiveDate' => 'effective date']);
        $manager = Employee::findOrFail($this->primaryId);
        $done = 0;
        $skipped = [];
        foreach (Employee::with(['manager', 'secondaryManager'])->whereIn('id', $this->selected)->get() as $employee) {
            if ($employee->id === $manager->id) {
                $skipped[] = $employee->display_name.' (cannot report to themselves)';
            } elseif ($employee->department_id !== $manager->department_id) {
                $skipped[] = $employee->display_name.' (different department)';
            } elseif ($this->reportsTo($manager->id, $employee->id)) {
                $skipped[] = $employee->display_name.' (would create a loop)';
            } else {
                $this->apply($employee, $manager->id, $employee->secondary_manager_id, $this->effectiveDate, $this->reason);
                $done++;
            }
        }
        session()->flash('status', $done.' '.str('person')->plural($done).' now report to '.$manager->display_name.'.'.($skipped ? ' Skipped: '.implode(', ', $skipped).'.' : ''));
        $this->selected = [];
        $this->close();
    }

    /** Does $start report (however far down) to $target? */
    private function reportsTo(int $start, int $target): bool
    {
        $seen = [];
        for ($current = $start; $current && ! in_array($current, $seen, true); $current = Employee::whereKey($current)->value('reporting_manager_id')) {
            if ($current === $target) {
                return true;
            }
            $seen[] = $current;
        }

        return false;
    }

    /** Save one reporting line, with its history and audit entry. */
    private function apply(Employee $employee, ?int $primary, ?int $secondary, string $date, string $reason): void
    {
        $name = fn (?Employee $e) => $e?->display_name;
        $before = ['primary' => $name($employee->manager), 'secondary' => $name($employee->secondaryManager)];
        $employee->update(['reporting_manager_id' => $primary, 'secondary_manager_id' => $secondary, 'reporting_effective_date' => $date]);
        $employee->load(['manager', 'secondaryManager']);
        $after = ['primary' => $name($employee->manager), 'secondary' => $name($employee->secondaryManager)];
        ReportingLineChange::create(['employee_id' => $employee->id, 'primary_manager_id' => $primary, 'secondary_manager_id' => $secondary,
            'effective_date' => $date, 'reason' => trim($reason), 'before' => $before, 'after' => $after, 'created_by' => auth()->id()]);
        if ($before['primary'] !== $after['primary']) {
            app(\App\Services\ApprovalRouting::class)->reassignPending($employee);
        }
        AuditLog::record('Reporting line changed', 'Employee', $employee->employee_code.' '.$employee->display_name, ['line manager' => ['from' => $before['primary'], 'to' => $after['primary']],
            'dotted-line manager' => ['from' => $before['secondary'], 'to' => $after['secondary']], 'reason' => trim($reason)]);
    }

    #[RequiresPermission('reporting_lines.update')]
    public function save(): void
    {
        $companyId = auth()->user()->company_id;
        $employee = Employee::with(['manager', 'secondaryManager'])->findOrFail($this->editingId);
        $this->validate([
            'primaryId' => ['nullable', Rule::exists('employees', 'id')->where('company_id', $companyId)->where('department_id', $employee->department_id), Rule::notIn([$employee->id]), $this->noLoop($employee)],
            'secondaryId' => ['nullable', Rule::exists('employees', 'id')->where('company_id', $companyId), Rule::notIn([$employee->id]), 'different:primaryId'],
            'effectiveDate' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'primaryId.not_in' => 'An employee cannot report to themselves.', 'primaryId.exists' => 'The line manager must be in the same department.', 'secondaryId.not_in' => 'An employee cannot report to themselves.',
            'secondaryId.different' => 'The dotted-line manager must be a different person.',
            'effectiveDate.before_or_equal' => 'The effective date cannot be in the future. Save the change on the day it starts.',
        ], ['primaryId' => 'primary manager', 'secondaryId' => 'dotted-line manager', 'effectiveDate' => 'effective date']);

        $this->apply($employee, $this->primaryId, $this->secondaryId, $this->effectiveDate, $this->reason);
        session()->flash('status', 'Reporting line saved for '.$employee->display_name.'.');
        $this->editingId = null;
    }

    /** The new line manager must not report (however far down) to this employee. */
    private function noLoop(Employee $employee): \Closure
    {
        return function ($attribute, $value, $fail) use ($employee) {
            $seen = [];
            for ($current = $value; $current && ! in_array($current, $seen, true); $current = Employee::whereKey($current)->value('reporting_manager_id')) {
                if ((int) $current === $employee->id) {
                    $fail('That person reports to this employee already, which would create a loop.');

                    return;
                }
                $seen[] = $current;
            }
        };
    }

    #[RequiresPermission('reporting_lines.export')]
    public function export()
    {
        $rows = $this->query()->with(['department', 'position', 'manager', 'secondaryManager'])->get();
        AuditLog::record('Reporting hierarchy exported', 'Employee', $rows->count().' rows');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Employee', 'Department', 'Position', 'Line manager', 'Dotted-line manager', 'Effective date']);
            foreach ($rows as $e) {
                fputcsv($out, [$e->employee_code, $e->display_name, $e->department?->name, $e->position?->name, $e->manager?->display_name, $e->secondaryManager?->display_name, $e->reporting_effective_date?->toDateString()]);
            }
            fclose($out);
        }, 'reporting-hierarchy-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function query()
    {
        return Employee::query()->orderBy('display_name')
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('display_name', 'ilike', "%{$this->search}%")->orWhere('employee_code', 'ilike', "%{$this->search}%")->orWhere('work_email', 'ilike', "%{$this->search}%")))
            ->when($this->departmentFilter, fn ($q) => $q->where('department_id', $this->departmentFilter))
            ->when($this->show === 'no_manager', fn ($q) => $q->whereNull('reporting_manager_id'))
            ->when($this->show === 'dotted', fn ($q) => $q->whereNotNull('secondary_manager_id'));
    }

    public function render()
    {
        $employees = $this->query()->with(['department', 'position', 'manager.position', 'secondaryManager.position'])->paginate(15);
        $bulkDepartments = $this->mode === 'bulk' ? Employee::whereIn('id', $this->selected)->pluck('department_id')->unique()->all() : [];
        $editing = $this->editingId ? Employee::with(['department', 'position'])->find($this->editingId) : null;
        $preview = [];
        if ($editing) {
            $draft = $editing->replicate();
            $draft->id = $editing->id;
            $draft->user_id = $editing->user_id;
            $draft->reporting_manager_id = $this->primaryId;
            $preview = ApprovalChain::for($draft);
        }

        return view('livewire.reporting-lines', [
            'employees' => $employees,
            'editing' => $editing,
            'preview' => $preview,
            'people' => Employee::with('position')->orderBy('display_name')->get(),
            'bulkPeople' => $this->mode === 'bulk' ? Employee::with('position')->whereIn('department_id', $bulkDepartments)->orderBy('display_name')->get() : collect(),
            'selectedPeople' => $this->mode === 'bulk' ? Employee::whereIn('id', $this->selected)->orderBy('display_name')->pluck('display_name') : collect(),
            'pickable' => $this->mode === 'pick' ? Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code', 'reporting_manager_id']) : collect(),
            'head' => $editing?->department_id ? Department::with('head.position')->find($editing->department_id)?->head : null,
            'departments' => Department::orderBy('name')->get(),
            'history' => $editing ? ReportingLineChange::where('employee_id', $editing->id)->latest('id')->limit(3)->get() : collect(),
        ]);
    }
}
