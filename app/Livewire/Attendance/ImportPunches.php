<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceUser;
use App\Models\AttendanceImport;
use App\Models\Employee;
use App\Services\Attendance\TerminalImport;
use App\Support\Csv;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** LA-16: read the CSV file of a terminal, show what would happen, then import it. */
class ImportPunches extends Component
{
    use WithFileUploads;

    public string $deviceId = '';

    public $file = null;

    public ?int $importId = null;

    /** @var array<string, string> hex of the terminal ID => employee, for numbers not linked yet */
    public array $link = [];

    public function sample(): StreamedResponse
    {
        return Csv::download('terminal-sample', TerminalImport::COLUMNS, [['101', '2026-12-21 08:57', ''], ['101', '2026-12-21 18:02', ''], ['102', '2026-12-21 09:14:30', 'in'], ['102', '2026-12-21 18:00:05', 'out']]);
    }

    #[RequiresPermission('attendance_imports.create')]
    public function readFile(TerminalImport $terminals): void
    {
        $this->validate([
            'deviceId' => ['required', Rule::exists('attendance_devices', 'id')->where('company_id', auth()->user()->company_id)->where('is_active', true)],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], ['file.max' => 'The file must be 2 MB or smaller.'], ['deviceId' => 'terminal']);
        $this->importId = AttendanceImport::create(['attendance_device_id' => (int) $this->deviceId, 'file_name' => mb_substr($this->file->getClientOriginalName(), 0, 255),
            'rows' => $terminals->read($this->file->getRealPath()), 'created_by' => auth()->id()])->id;
        $this->reset('file', 'link');
    }

    #[RequiresPermission('attendance_devices.update')]
    public function linkIds(): void
    {
        $import = AttendanceImport::where('status', 'preview')->findOrFail($this->importId);
        $chosen = array_filter($this->link);
        $people = Employee::whereIn('id', $chosen)->pluck('id')->all();
        $numbers = collect($import->rows)->pluck('id')->map(fn ($n) => (string) $n);
        foreach ($chosen as $number => $employeeId) {
            $number = ctype_xdigit((string) $number) && strlen((string) $number) % 2 === 0 ? hex2bin((string) $number) : '';
            abort_unless(in_array((int) $employeeId, $people, true) && $numbers->contains($number), 403);
            AttendanceDeviceUser::firstOrCreate(['attendance_device_id' => $import->attendance_device_id, 'terminal_id' => $number], ['employee_id' => (int) $employeeId]);
        }
        $this->link = [];
        session()->flash('status', count($chosen).' terminal ID(s) linked.');
    }

    #[RequiresPermission('attendance_imports.create')]
    public function confirm(int $id, TerminalImport $terminals): void
    {
        $result = $terminals->import($id);
        $this->importId = null;
        session()->flash('status', "{$result['added']} added, {$result['duplicates']} already there, {$result['refused']} not imported.");
    }

    #[RequiresPermission('attendance_imports.create')]
    public function cancel(int $id): void
    {
        AttendanceImport::where('status', 'preview')->findOrFail($id)->update(['status' => 'cancelled', 'rows' => null]);
        $this->importId = null;
    }

    public function select(int $id): void
    {
        $this->importId = AttendanceImport::where('status', 'preview')->findOrFail($id)->id;
    }

    public function render()
    {
        $import = $this->importId ? AttendanceImport::with('device')->where('status', 'preview')->find($this->importId) : null;
        $rows = collect($import ? app(TerminalImport::class)->check($import) : []);
        $unknown = $rows->whereNull('employee')->pluck('id')->filter(fn ($id) => $id !== '')->unique()->values();

        return view('livewire.attendance.import', [
            'devices' => AttendanceDevice::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'import' => $import, 'counts' => $rows->countBy('result'),
            // Problems first; a long file is cut here, never in the import itself.
            'rows' => $rows->sortBy(fn ($r) => $r['result'] === 'error' ? 0 : 1)->take(200), 'total' => $rows->count(), 'unknown' => $unknown,
            'people' => $unknown->isNotEmpty() ? Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']) : collect(),
            'log' => AttendanceImport::with('device', 'creator')->latest('id')->limit(30)->get(['id', 'attendance_device_id', 'file_name', 'status', 'added', 'duplicates', 'refused', 'created_by', 'created_at']),
        ]);
    }
}
