<?php

namespace App\Livewire\Leave;

use App\Models\Employee;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Model;

/** LA-03: working days and hours. */
class Schedules extends SetupPage
{
    protected string $branch = 'work_schedules';

    protected function model(): string
    {
        return WorkSchedule::class;
    }

    protected function title(): string
    {
        return 'Work schedules';
    }

    protected function subtitle(): string
    {
        return 'Working days decide how many days a leave request costs.';
    }

    private const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    protected function isLive(Model|array $row): bool
    {
        return true;
    }

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100']],
            'country' => ['label' => 'Used for country', 'type' => 'select', 'options' => ['' => 'Any'] + array_combine(Employee::COUNTRIES, Employee::COUNTRIES), 'rules' => ['nullable', 'string']],
            'days' => ['label' => 'Working days', 'type' => 'checks', 'default' => [1, 2, 3, 4, 5], 'options' => self::DAYS, 'rules' => ['required', 'array', 'min:1']],
            'start_time' => ['label' => 'Start', 'type' => 'time', 'default' => '09:00', 'rules' => ['required', 'date_format:H:i']],
            'end_time' => ['label' => 'End', 'type' => 'time', 'default' => '18:00', 'rules' => ['required', 'date_format:H:i']],
            'break_minutes' => ['label' => 'Break (minutes)', 'type' => 'number', 'default' => 60, 'rules' => ['required', 'integer', 'min:0', 'max:480']],
            'grace_minutes' => ['label' => 'Late grace (minutes)', 'type' => 'number', 'default' => 10, 'rules' => ['required', 'integer', 'min:0', 'max:240']],
            'timezone' => ['label' => 'Time zone', 'type' => 'text', 'default' => 'Asia/Dhaka', 'rules' => ['required', 'timezone']],
            'is_default' => ['label' => 'Default for everyone else', 'type' => 'check', 'rules' => ['boolean']],
        ];
    }

    protected function saved(Model $row): void
    {
        if ($row->is_default) {
            WorkSchedule::whereKeyNot($row->id)->update(['is_default' => false]);
        }
    }

    protected function columns(): array
    {
        return ['Name' => fn ($r) => $r->name, 'Days' => fn ($r) => collect($r->days)->map(fn ($d) => self::DAYS[$d])->implode(', '),
            'Hours' => fn ($r) => $r->start_time.' to '.$r->end_time, 'Country' => fn ($r) => $r->country ?: 'Any', 'Default' => fn ($r) => $r->is_default ? 'Yes' : ''];
    }
}
