<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceDay;
use App\Models\AttendanceViolation;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\Leave\BalanceSheet;
use App\Support\Access;
use App\Support\Csv;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** LA-25: month reports about the people in reach. Each report needs the permission of the records it shows. */
class Reports extends Component
{
    use PicksMonth;

    public const TYPES = ['summary' => 'Attendance summary', 'balances' => 'Leave balances of the year', 'utilization' => 'Leave taken and requested', 'violations' => 'Violations and deductions'];

    /** The access branch behind each report. */
    private const BRANCH = ['summary' => 'attendance_records', 'balances' => 'leave_balances', 'utilization' => 'leave_requests', 'violations' => 'attendance_violations'];

    #[Url]
    public string $type = 'summary';

    #[Url]
    public string $department = '';

    public string $search = '';

    /** @return array<string, string> the reports this person may open */
    private function types(): array
    {
        return array_filter(self::TYPES, fn ($key) => auth()->user()->can(self::BRANCH[$key].'.view'), ARRAY_FILTER_USE_KEY);
    }

    private function people(): Builder
    {
        $like = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return Access::limit(Employee::withArchived(), auth()->user(), self::BRANCH[$this->type])
            ->when($this->department !== '', fn ($q) => $q->where('department_id', (int) $this->department))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('display_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)));
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} headings and rows */
    private function build(): array
    {
        if (! array_key_exists($this->type, $this->types())) {
            $this->type = (string) array_key_first($this->types());
        }
        $from = $this->start();
        $to = $from->copy()->endOfMonth();
        $who = fn (?Employee $e) => [$e?->employee_code, $e?->display_name, $e?->department?->name];
        $inReach = fn (Builder $q) => $q->with('employee.department')->whereIn('employee_id', $this->people()->select('employees.id'));

        return match ($this->type) {
            'summary' => [['ID', 'Name', 'Department', 'Days worked', 'Late days', 'Early exits', 'Absent', 'Missing check-out', 'On leave', 'Net hours'],
                $inReach(AttendanceDay::query())->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
                    ->selectRaw("employee_id, count(check_in) as worked, count(*) filter (where late_minutes > 0) as late, count(*) filter (where early_minutes > 0) as early,
                        count(*) filter (where status = 'absent') as absent, count(*) filter (where status = 'missing_checkout') as missing, count(*) filter (where status = 'on_leave') as away, coalesce(sum(net_minutes), 0) as minutes")
                    ->groupBy('employee_id')->get()->sortBy('employee.display_name')
                    ->map(fn ($r) => [...$who($r->employee), $r->worked, $r->late, $r->early, $r->absent, $r->missing, $r->away, round($r->minutes / 60, 1)])->values()->all()],
            'balances' => [BalanceSheet::HEADINGS, app(BalanceSheet::class)->rows($this->people()->whereNull('archived_at')->with('department')->orderBy('display_name')->get(), $from->year)->all()],
            'utilization' => [['ID', 'Name', 'Department', 'Leave type', 'From', 'To', 'Days', 'Days in this month', 'Status'],
                $inReach(LeaveRequest::query())->with('type')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->orderBy('start_date')->get()
                    ->map(fn (LeaveRequest $r) => [...$who($r->employee), $r->type->name, $r->start_date->toDateString(), $r->end_date->toDateString(), $r->days,
                        $r->daysWithin($from->toDateString(), $to->toDateString()), LeaveRequest::STATUSES[$r->status]])->all()],
            default => [['ID', 'Name', 'Department', 'Reference', 'Violation', 'Number of days', 'Action', 'Days deducted', 'Leave type', 'Status'],
                $inReach(AttendanceViolation::query())->with('leaveType')->whereDate('month', $from)->orderBy('id')->get()
                    ->map(fn (AttendanceViolation $v) => [...$who($v->employee), $v->reference(), AttendanceViolation::RULES[$v->rule], count($v->dates), AttendanceViolation::ACTIONS[$v->action], $v->days, $v->leaveType?->name, AttendanceViolation::STATUSES[$v->status]])->all()],
        };
    }

    #[RequiresPermission('attendance_records.export', 'leave_balances.export', 'leave_requests.export', 'attendance_violations.export')]
    public function export(): StreamedResponse
    {
        [$headings, $rows] = $this->build();
        abort_unless(auth()->user()->can(self::BRANCH[$this->type].'.export'), 403);
        AuditLog::record('Report exported', 'Report', self::TYPES[$this->type].' '.$this->month, ['rows' => count($rows)]);

        return Csv::download($this->type.'-'.$this->month, $headings, $rows);
    }

    public function render()
    {
        [$headings, $rows] = $this->build();

        return view('livewire.attendance.reports', ['headings' => $headings, 'rows' => $rows, 'types' => $this->types(), 'mayExport' => auth()->user()->can(self::BRANCH[$this->type].'.export'),
            'departments' => Department::whereIn('id', Access::limit(Employee::withArchived(), auth()->user(), self::BRANCH[$this->type])->select('department_id'))->orderBy('name')->pluck('name', 'id')]);
    }
}
