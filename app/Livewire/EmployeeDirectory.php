<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Support\Access;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class EmployeeDirectory extends Component
{
    use Concerns\RemovesEmployees;
    use WithPagination;

    /** Quick filter chips under the filters: key => label. */
    public const CHIPS = ['all' => 'All', 'onsite' => 'On-site', 'remote' => 'Remote', 'hybrid' => 'Hybrid', 'on_leave' => 'On Leave', 'Permanent' => 'Permanent', 'Probation' => 'Probation', 'Intern' => 'Intern'];

    /** Work arrangement filter: value => label. On-site means the Office arrangement. */
    public const ARRANGEMENTS = ['Office' => 'On-site (Office)', 'Hybrid' => 'Hybrid', 'Remote' => 'Remote / WFH'];

    public string $search = '';

    public string $country = '';

    public ?int $departmentId = null;

    public string $status = '';

    public string $office = '';

    #[Url(except: '')]
    public string $arrangement = '';

    #[Url(except: 'all')]
    public string $chip = 'all';

    /** Whose people are listed: '' everyone, 'team' my team, 'department' my department. See Access::circle(). */
    #[Url(except: '')]
    public string $circle = '';

    /** newest | oldest | name | name_desc | code — newest added first unless HR picks another order. */
    #[Url(except: 'newest')]
    public string $sort = 'newest';

    public const SORTS = ['newest' => 'Newest added first', 'oldest' => 'Oldest added first', 'name' => 'Name (A–Z)', 'name_desc' => 'Name (Z–A)', 'code' => 'Employee ID'];

    #[Url(as: 'view')]
    public string $layout = 'list';

    public int $perPage = 10;

    public function updated($property): void
    {
        $this->resetPage();
    }

    public function setLayout(string $layout): void
    {
        $this->layout = in_array($layout, ['grid', 'org'], true) ? $layout : 'list';
    }

    public function setChip(string $chip): void
    {
        $this->chip = array_key_exists($chip, self::CHIPS) ? $chip : 'all';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'country', 'departmentId', 'status', 'office', 'arrangement', 'chip', 'circle');
        $this->resetPage();
    }

    public function setCircle(string $circle): void
    {
        $this->circle = in_array($circle, ['team', 'department'], true) ? $circle : '';
        $this->resetPage();
    }

    /** The signed-in user's own employee record id (0 when they have none). */
    private function myEmployeeId(): int
    {
        return (int) Employee::where('user_id', auth()->id())->value('id');
    }

    public static function seesArchived(): bool
    {
        return auth()->user()->can('work_details.archive') || auth()->user()->can('work_details.delete');
    }

    private function inCircle(Builder $everyone, string $circle): Builder
    {
        $user = auth()->user();

        return ($circle === 'team' && $user->may('my_team.view') ? $everyone : Access::limit($everyone, $user, 'directory'))
            ->when(in_array($circle, ['team', 'department'], true), fn ($q) => $q->whereIn('employees.id', Access::circle($user, $circle)->select('employees.id')));
    }

    /** The filtered list, without the chip, so each chip can show its own count. */
    private function filtered(): Builder
    {
        // "Archived" in the status filter swaps the list for the archived people, for those who may restore them.
        $archived = $this->status === 'archived' && self::seesArchived();

        // Everyone may see the names of their own team; anyone else only as far as "Employee directory" reaches.
        $everyone = $archived ? Employee::onlyArchived() : Employee::query();

        return $this->inCircle($everyone, $this->circle)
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
            ->when($this->status && ! $archived, fn ($q) => $q->where('status', $this->status))
            ->when($this->office, fn ($q) => $q->where('office_city', $this->office))
            ->when(isset(self::ARRANGEMENTS[$this->arrangement]), fn ($q) => $q->where('work_arrangement', $this->arrangement));
    }

    private function applyChip(Builder $q, string $chip): Builder
    {
        return match ($chip) {
            'remote' => $q->where('work_arrangement', 'Remote'),
            'onsite' => $q->where('work_arrangement', 'Office'),
            'hybrid' => $q->where('work_arrangement', 'Hybrid'),
            'on_leave' => $q->where('status', 'on_leave'),
            'all' => $q,
            default => $q->where('employment_type', $chip),
        };
    }

    #[RequiresPermission('directory.export')]
    public function export()
    {
        $rows = $this->sorted($this->applyChip($this->filtered(), $this->chip))->with(['department', 'position'])->get();
        AuditLog::record('Employee directory exported', 'Employee', null, ['rows' => $rows->count()]);

        // Keep a spreadsheet from running a cell as a formula.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee ID', 'Name', 'Position', 'Department', 'Contact number', 'Email', 'Employment type', 'Work arrangement', 'Joined', 'Status']);
            foreach ($rows as $e) {
                fputcsv($out, array_map($safe, [
                    $e->employee_code, $e->display_name, $e->position?->name, $e->department?->name, $e->work_phone,
                    $e->work_email, $e->employment_type, $e->work_arrangement, $e->join_date?->format('d M Y'), self::statusLabel($e->status),
                ]));
            }
            fclose($out);
        }, 'employee-directory-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Order of the list: by when each employee was added (the id breaks ties), name or employee ID. */
    private function sorted(Builder $q): Builder
    {
        return match ($this->sort) {
            'oldest' => $q->orderBy('employees.created_at')->orderBy('employees.id'),
            'name' => $q->orderBy('display_name'),
            'name_desc' => $q->orderByDesc('display_name'),
            'code' => $q->orderBy('employee_code'),
            default => $q->orderByDesc('employees.created_at')->orderByDesc('employees.id'),
        };
    }

    public static function statusLabel(string $status): string
    {
        return ['active' => 'Active', 'on_leave' => 'On Leave', 'pre_join' => 'Pre-join'][$status] ?? ucfirst($status);
    }

    public function render()
    {
        $employees = $this->sorted($this->applyChip($this->filtered(), $this->chip))
            ->with(['department', 'position'])
            ->paginate(in_array($this->perPage, [10, 20, 50]) ? $this->perPage : 10);

        // By-department view: department, then position, then people (no paging; capped for very large companies).
        $groups = $this->layout === 'org'
            ? $this->applyChip($this->filtered(), $this->chip)->with(['department', 'position'])->orderBy('display_name')->limit(1000)->get()
                ->groupBy(fn ($e) => $e->department?->name ?? 'No department')->sortKeys()
                ->map(fn ($people) => $people->groupBy(fn ($e) => $e->position?->name ?? 'No position')->sortKeys())
            : collect();
        $user = auth()->user();
        $heads = Department::whereNotNull('head_id')->pluck('head_id', 'name');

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
            'arrangements' => self::ARRANGEMENTS,
            'departments' => Department::orderBy('name')->get(),
            'countries' => Employee::COUNTRIES,
            'offices' => Employee::whereNotNull('office_city')->distinct()->orderBy('office_city')->pluck('office_city'),
            'chips' => self::CHIPS,
            'chipCounts' => $chipCounts,
            'circleCounts' => ['' => $total, 'team' => $this->inCircle(Employee::query(), 'team')->count(), 'department' => $this->inCircle(Employee::query(), 'department')->count()],
            'leads' => Access::leads($user),
            'groups' => $groups,
            'heads' => $heads,
            'seesArchived' => self::seesArchived(),
        ] + $this->removalData());
    }
}
