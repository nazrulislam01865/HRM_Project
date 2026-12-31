<?php

namespace App\Livewire\Attendance;

use App\Livewire\Leave\SetupPage;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceUser;
use App\Models\AttendanceImport;
use App\Models\AttendanceLocation;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Model;

/** LA-16: the attendance terminals of the company. */
class Terminals extends SetupPage
{
    protected string $branch = 'attendance_devices';

    protected function model(): string
    {
        return AttendanceDevice::class;
    }

    protected function title(): string
    {
        return 'Attendance terminals';
    }

    protected function subtitle(): string
    {
        return 'Fingerprint, face or card terminals. Their punches come in as a CSV file; there is no live connection.';
    }

    protected function isLive(Model|array $row): bool
    {
        return (bool) $row['is_active'];
    }

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100', $this->unique('attendance_devices', 'name')]],
            'model' => ['label' => 'Manufacturer and model', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:150']],
            'attendance_location_id' => ['label' => 'Location', 'type' => 'select', 'options' => ['' => 'Not set'] + AttendanceLocation::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable', $this->inCompany('attendance_locations')]],
            'timezone' => ['label' => 'Time zone of its clock', 'type' => 'text', 'default' => WorkSchedule::where('is_default', true)->value('timezone') ?? 'Asia/Dhaka', 'rules' => ['required', 'timezone'], 'hint' => 'For example Asia/Dhaka.'],
            'is_active' => ['label' => 'Active', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    protected function columns(): array
    {
        $last = AttendanceImport::where('status', 'completed')->selectRaw('attendance_device_id, max(updated_at) as at')->groupBy('attendance_device_id')->pluck('at', 'attendance_device_id');

        return ['Name' => fn ($r) => $r->name, 'Model' => fn ($r) => $r->model, 'Location' => fn ($r) => $r->location?->name, 'Time zone' => fn ($r) => $r->timezone,
            'Employees' => fn ($r) => AttendanceDeviceUser::where('attendance_device_id', $r->id)->count(), 'Last import' => fn ($r) => isset($last[$r->id]) ? substr($last[$r->id], 0, 10) : 'Never',
            'Status' => fn ($r) => $r->is_active ? 'Active' : 'Inactive'];
    }

    protected function rows()
    {
        return AttendanceDevice::with('location')->orderBy('name')->get();
    }
}
