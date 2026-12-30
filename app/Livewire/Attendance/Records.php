<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceDay;
use App\Models\AttendanceViolation;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Services\ApprovalRouting;
use App\Services\Attendance\PolicyResolver;
use App\Services\Attendance\Punches;
use App\Support\Access;
use App\Support\Csv;
use App\Support\RequiresPermission;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** LA-21: the attendance of the people in reach: their team for a manager, everyone for HR. */
class Records extends Component
{
    use WithPagination;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $department = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    public ?int $detailId = null;

    public function updated(string $name): void
    {
        if (in_array($name, ['from', 'to', 'department', 'status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function close(): void
    {
        $this->detailId = null;
    }

    /** @return array{0: Carbon, 1: Carbon} at most a year, in order */
    private function period(): array
    {
        $read = fn (string $v) => Carbon::canBeCreatedFromFormat($v, 'Y-m-d') ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        $to = $read($this->to) ?? today();
        $from = $read($this->from) ?? $to->copy();
        $from = $from->gt($to) ? $to->copy() : $from;

        return [$from->lt($to->copy()->subYear()) ? $to->copy()->subYear() : $from, $to];
    }

    private function people(): Builder
    {
        return Access::limit(Employee::query(), auth()->user(), 'attendance_records')
            ->when($this->department !== '', fn ($q) => $q->where('department_id', (int) $this->department))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('display_name', 'ilike', '%'.trim($this->search).'%')->orWhere('employee_code', 'ilike', '%'.trim($this->search).'%')));
    }

    private function days(): Builder
    {
        [$from, $to] = $this->period();

        return AttendanceDay::whereIn('employee_id', $this->people()->select('employees.id'))->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to);
    }

    private function filtered(): Builder
    {
        return $this->days()->with('employee.department')
            ->when($this->status === 'exceptions', fn ($q) => $q->whereIn('status', AttendanceDay::EXCEPTIONS))
            ->when($this->status !== '' && $this->status !== 'exceptions', fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('work_date')->orderBy('employee_id');
    }

    #[RequiresPermission('attendance_records.export')]
    public function export(): StreamedResponse
    {
        [$from, $to] = $this->period();
        $query = $this->filtered();
        AuditLog::record('Attendance exported', 'Report', 'Attendance '.$from->toDateString().' to '.$to->toDateString(), ['rows' => (clone $query)->count(), 'status' => $this->status ?: 'all']);
        $rows = $query->lazy(500)->map(fn (AttendanceDay $d) => [$d->employee->employee_code, $d->employee->display_name, $d->employee->department?->name, $d->work_date->toDateString(), AttendanceDay::STATUSES[$d->status],
            $d->clock('check_in'), $d->clock('check_out'), $d->break_minutes, $d->net_minutes, $d->late_minutes, $d->early_minutes, $d->mode, $d->rules['shift'] ?? '', $d->note]);

        return Csv::download('attendance', ['ID', 'Name', 'Department', 'Date', 'Status', 'Check in', 'Check out', 'Break minutes', 'Net minutes', 'Late minutes', 'Early minutes', 'Worked from', 'Shift', 'Note'], $rows);
    }

    /** People with an attendance policy who have nothing recorded for today yet. @return Collection<int, Employee> */
    private function notIn(): Collection
    {
        [$from, $to] = $this->period();
        if (! today()->betweenIncluded($from, $to)) {
            return collect();
        }
        $resolver = app(PolicyResolver::class);
        $rules = $resolver->rules(auth()->user()->company_id);
        $here = AttendanceDay::whereDate('work_date', today())->pluck('employee_id');

        return $this->people()->whereNotIn('employees.id', $here)->orderBy('display_name')->get()
            ->filter(fn (Employee $e) => (! $e->join_date || $e->join_date->lte(today())) && $resolver->ruleFor($e, today(), $rules))->values();
    }

    public function render()
    {
        [$from, $to] = $this->period();
        [$this->from, $this->to] = [$from->toDateString(), $to->toDateString()];
        $counts = $this->days()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $sum = fn (array $statuses) => (int) $counts->only($statuses)->sum();
        $detail = $this->detailId ? $this->days()->with('employee', 'correction')->find($this->detailId) : null;

        return view('livewire.attendance.records', [
            'rows' => $this->filtered()->paginate(25), 'counts' => collect(AttendanceDay::STATUSES)->map(fn ($label, $key) => (int) ($counts[$key] ?? 0))->filter(),
            'kpis' => ['Present or regularized' => $sum(['present', 'regularized', 'working']), 'Late' => $sum(['late']), 'Absent' => $sum(['absent']), 'Other exceptions' => $sum(['early_exit', 'insufficient', 'missing_checkout'])],
            'notIn' => $this->notIn(),
            'departments' => Department::whereIn('id', Access::limit(Employee::query(), auth()->user(), 'attendance_records')->select('department_id'))->orderBy('name')->pluck('name', 'id'),
            'waiting' => app(ApprovalRouting::class)->waitingFor(auth()->user())->whereIn('workflow', ['attendance_corrections', 'wfh_requests'])->countBy('workflow'),
            'penalties' => auth()->user()->can('attendance_violations.view') ? AttendanceViolation::where('status', 'pending')->whereIn('employee_id', Access::limit(Employee::withArchived(), auth()->user(), 'attendance_violations')->select('employees.id'))->oldest('month')->pluck('month') : collect(),
            'detail' => $detail, 'events' => $detail ? app(Punches::class)->events($detail->employee, $detail->work_date->toDateString()) : collect(),
        ]);
    }
}
