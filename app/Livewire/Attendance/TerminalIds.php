<?php

namespace App\Livewire\Attendance;

use App\Livewire\Leave\SetupPage;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceUser;
use App\Models\Employee;
use Illuminate\Validation\Rule;

/** LA-16: which employee a number in a terminal stands for. */
class TerminalIds extends SetupPage
{
    protected string $branch = 'attendance_devices';

    protected function model(): string
    {
        return AttendanceDeviceUser::class;
    }

    protected function title(): string
    {
        return 'Terminal IDs';
    }

    protected function subtitle(): string
    {
        return 'The number each employee has in a terminal. Punches of a number that is not listed here are not imported.';
    }

    protected function fields(): array
    {
        return [
            'attendance_device_id' => ['label' => 'Terminal', 'type' => 'select', 'options' => ['' => 'Choose…'] + AttendanceDevice::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['required', $this->inCompany('attendance_devices')]],
            'terminal_id' => ['label' => 'Terminal ID', 'type' => 'text', 'rules' => ['required', 'string', 'max:50',
                Rule::unique('attendance_device_users', 'terminal_id')->where('attendance_device_id', (int) ($this->form['attendance_device_id'] ?? 0))->ignore($this->editingId)]],
            'employee_id' => ['label' => 'Employee', 'type' => 'select', 'options' => ['' => 'Choose…'] + Employee::orderBy('display_name')->pluck('display_name', 'id')->all(), 'rules' => ['required', $this->inCompany('employees')]],
        ];
    }

    protected function columns(): array
    {
        return ['Terminal' => fn ($r) => $r->device->name, 'Terminal ID' => fn ($r) => $r->terminal_id, 'Employee' => fn ($r) => $r->employee->display_name.' ('.$r->employee->employee_code.')'];
    }

    protected function rows()
    {
        return AttendanceDeviceUser::with('device', 'employee')->orderBy('attendance_device_id')->orderBy('terminal_id')->get();
    }
}
