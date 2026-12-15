<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class EmployeeDirectory extends Component
{
    use WithPagination;

    /** Quick filter chips under the filters: key => label. */
    public const CHIPS = ['all' => 'All', 'Permanent' => 'Permanent', 'Probation' => 'Probation', 'Intern' => 'Intern', 'remote' => 'Remote', 'on_leave' => 'On Leave'];

    public string $search = '';

    public string $country = '';

    public ?int $departmentId = null;

    public string $status = '';

    public string $office = '';

    public string $chip = 'all';

    #[Url(as: 'view')]
    public string $layout = 'list';

    public int $perPage = 10;

    public function updated($property): void
    {
        $this->resetPage();
    }

    public function setLayout(string $layout): void
    {
        $this->layout = $layout === 'grid' ? 'grid' : 'list';
    }

    public function setChip(string $chip): void
    {
        $this->chip = array_key_exists($chip, self::CHIPS) ? $chip : 'all';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'country', 'departmentId', 'status', 'office', 'chip');
        $this->resetPage();
    }

    /** The filtered list, without the chip, so each chip can show its own count. */
    private function filtered(): Builder
    {
        return Employee::query()
            ->when($this->search, function ($q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';
                $q->where(fn ($w) => $w->where('display_name', 'ilike', $term)
                    ->orWhere('employee_code', 'ilike', $term)
                    ->orWhere('work_email', 'ilike', $term)
                    ->orWhere('work_phone', 'ilike', $term)
                    ->orWhereHas('position', fn ($p) => $p->where('name', 'ilike', $term)));
            })
            ->when($this->country, fn ($q) => $q->where('work_country', $this->country))
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->office, fn ($q) => $q->where('office_city', $this->office));
    }

    private function applyChip(Builder $q, string $chip): Builder
    {
        return match ($chip) {
            'remote' => $q->where('work_arrangement', 'Remote'),
            'on_leave' => $q->where('status', 'on_leave'),
            'all' => $q,
            default => $q->where('employment_type', $chip),
        };
    }

    public function export()
    {
        $rows = $this->applyChip($this->filtered(), $this->chip)->with(['department', 'position'])->orderBy('employee_code')->get();
        AuditLog::record('Employee directory exported', 'Employee', null, ['rows' => $rows->count()]);

        // Keep a spreadsheet from running a cell as a formula.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee ID', 'Name', 'Position', 'Department', 'Contact number', 'Email', 'Employment type', 'Joined', 'Status']);
            foreach ($rows as $e) {
                fputcsv($out, array_map($safe, [
                    $e->employee_code, $e->display_name, $e->position?->name, $e->department?->name, $e->work_phone,
                    $e->work_email, $e->employment_type, $e->join_date?->format('d M Y'), self::statusLabel($e->status),
                ]));
            }
            fclose($out);
        }, 'employee-directory-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public static function statusLabel(string $status): string
    {
        return ['active' => 'Active', 'on_leave' => 'On Leave', 'pre_join' => 'Pre-join'][$status] ?? ucfirst($status);
    }

    public function render()
    {
        $employees = $this->applyChip($this->filtered(), $this->chip)
            ->with(['department', 'position'])
            ->orderBy('employee_code')
            ->paginate(in_array($this->perPage, [10, 20, 50]) ? $this->perPage : 10);

        $chipCounts = [];
        foreach (array_keys(self::CHIPS) as $key) {
            $chipCounts[$key] = $this->applyChip($this->filtered(), $key)->count();
        }

        $total = Employee::count();
        $active = Employee::where('status', 'active')->count();

        return view('livewire.employee-directory', [
            'employees' => $employees,
            'total' => $total,
            'newThisMonth' => Employee::where('created_at', '>=', now()->startOfMonth())->count(),
            'active' => $active,
            'activePercent' => $total ? (int) round($active / $total * 100) : 0,
            'onLeave' => Employee::where('status', 'on_leave')->count(),
            'remote' => Employee::where('work_arrangement', 'Remote')->count(),
            'departments' => Department::orderBy('name')->get(),
            'countries' => Employee::COUNTRIES,
            'offices' => Employee::whereNotNull('office_city')->distinct()->orderBy('office_city')->pluck('office_city'),
            'chips' => self::CHIPS,
            'chipCounts' => $chipCounts,
        ]);
    }
}
