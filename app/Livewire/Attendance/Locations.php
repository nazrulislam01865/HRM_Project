<?php

namespace App\Livewire\Attendance;

use App\Livewire\Leave\SetupPage;
use App\Models\AttendanceAssignmentRule;
use App\Models\AttendanceLocation;
use Illuminate\Database\Eloquent\Model;

/** LA-15: workplaces and how attendance is recorded there. An assignment rule gives them to people. */
class Locations extends SetupPage
{
    protected string $branch = 'attendance_locations';

    protected function model(): string
    {
        return AttendanceLocation::class;
    }

    protected function title(): string
    {
        return 'Attendance locations';
    }

    protected function subtitle(): string
    {
        return 'Where people may check in and how. Choose the location in Attendance assignment.';
    }

    protected function isLive(Model|array $row): bool
    {
        return (bool) $row['is_active'];
    }

    protected function extra(): array
    {
        return ['livewire.attendance.your-address', ['ip' => request()->ip()]];
    }

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100', $this->unique('attendance_locations', 'name')]],
            'city' => ['label' => 'Office city', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:100']],
            'method' => ['label' => 'How attendance is recorded', 'type' => 'select', 'default' => 'web', 'options' => AttendanceLocation::METHODS, 'rules' => ['required', 'in:web,network,device']],
            'networks' => ['label' => 'Office network addresses', 'type' => 'text', 'rules' => ['nullable', 'required_if:form.method,network', 'string', 'max:1000', function ($attribute, $value, $fail) {
                foreach (AttendanceLocation::split($value) as $network) {
                    [$ip, $bits] = array_pad(explode('/', $network, 2), 2, null);
                    $max = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
                    if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits < 1 || (int) $bits > $max))) {
                        $fail("$network is not a network address.");
                    }
                }
            }], 'hint' => 'For the office network only. One or more addresses or ranges, separated by commas, for example 192.0.2.0/24.'],
            'is_active' => ['label' => 'Active', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    /** Switching off a location in use would quietly let everybody check in from anywhere. */
    protected function check(array $data): array
    {
        return ! $data['is_active'] && $this->editingId && AttendanceAssignmentRule::where('attendance_location_id', $this->editingId)->where('is_active', true)->exists()
            ? ['is_active' => 'An active assignment rule uses this location. Change the rule first.'] : [];
    }

    protected function columns(): array
    {
        return ['Name' => fn ($r) => $r->name, 'Office city' => fn ($r) => $r->city, 'Method' => fn ($r) => AttendanceLocation::METHODS[$r->method], 'Network' => fn ($r) => $r->networks,
            'Rules' => fn ($r) => AttendanceAssignmentRule::where('attendance_location_id', $r->id)->count(), 'Status' => fn ($r) => $r->is_active ? 'Active' : 'Inactive'];
    }
}
