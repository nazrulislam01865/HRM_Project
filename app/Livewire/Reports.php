<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use Livewire\Component;

class Reports extends Component
{
    public const TYPES = [
        'headcount' => 'Headcount by department',
        'roster' => 'Employee roster',
        'joiners' => 'New joiners',
        'onboarding' => 'Onboarding progress',
    ];

    public string $type = 'headcount';

    public ?int $departmentId = null;

    public string $from = '';

    public string $to = '';

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} headings and rows */
    private function build(): array
    {
        $employees = Employee::with(['department', 'position', 'profile'])
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->when($this->from, fn ($q) => $q->whereDate('join_date', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('join_date', '<=', $this->to))
            ->orderBy('display_name')->get();

        return match ($this->type) {
            'roster' => [
                ['ID', 'Name', 'Department', 'Position', 'Work email', 'Country', 'City', 'Type', 'Joined', 'Status'],
                $employees->map(fn ($e) => [$e->employee_code, $e->display_name, $e->department?->name, $e->position?->name, $e->work_email, $e->work_country, $e->office_city, $e->employment_type, $e->join_date?->format('Y-m-d'), $e->status])->all(),
            ],
            'joiners' => [
                ['ID', 'Name', 'Department', 'Position', 'Joined', 'Type'],
                $employees->sortByDesc('join_date')->map(fn ($e) => [$e->employee_code, $e->display_name, $e->department?->name, $e->position?->name, $e->join_date?->format('Y-m-d'), $e->employment_type])->values()->all(),
            ],
            'onboarding' => [
                ['ID', 'Name', 'Department', 'Profile status', 'Onboarding %'],
                $employees->map(fn ($e) => [$e->employee_code, $e->display_name, $e->department?->name, $e->profileStatus(), $e->onboardingPercent().'%'])->all(),
            ],
            default => [
                ['Department', 'Employees', 'Active', 'Pre-join'],
                $employees->groupBy(fn ($e) => $e->department?->name ?? 'Unassigned')->map(fn ($g, $name) => [
                    $name, $g->count(), $g->where('status', 'active')->count(), $g->where('status', 'pre_join')->count(),
                ])->sortKeys()->values()->all(),
            ],
        };
    }

    #[\App\Support\RequiresPermission('reports.export')]
    public function export()
    {
        [$headings, $rows] = $this->build();
        AuditLog::record('Report exported', 'Report', self::TYPES[$this->type], ['rows' => count($rows)]);

        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headings);
            foreach ($rows as $row) {
                // Prefix cells that a spreadsheet would run as a formula.
                fputcsv($out, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@\t\r]/', $c) ? "'".$c : $c, $row));
            }
            fclose($out);
        }, $this->type.'-report-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        [$headings, $rows] = $this->build();

        return view('livewire.reports', [
            'headings' => $headings, 'rows' => $rows,
            'departments' => Department::orderBy('name')->get(),
            'total' => Employee::count(),
        ]);
    }
}
