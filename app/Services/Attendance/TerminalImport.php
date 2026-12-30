<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDeviceUser;
use App\Models\AttendanceEvent;
use App\Models\AttendanceImport;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\Leave\DayCounter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * LA-16: punches of an attendance terminal, from its CSV file. The same file can be imported again: what is already
 * there is skipped. A punch without a type is kept as a "scan"; the first scan of a day is the arrival, the last one the departure.
 */
class TerminalImport
{
    public const COLUMNS = ['terminal_id', 'time', 'type'];

    public const MAX_ROWS = 5000;

    public function __construct(private DayCounter $counter, private DayBuilder $days, private Periods $periods) {}

    /** @return array<int, array{line: int, id: string, time: string, type: string}> */
    public function read(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($handle, escape: '') ?: []);
        if ($missing = array_diff(['terminal_id', 'time'], $header)) {
            fclose($handle);
            $this->refuse('Missing column(s): '.implode(', ', $missing).'. Download the sample to see the expected format.');
        }
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if (trim(implode('', array_map('strval', $cells))) === '') {
                continue;
            }
            // A file in another encoding would otherwise not fit in the database.
            $cells = array_map(fn ($c) => mb_substr(trim(mb_scrub((string) $c)), 0, 50), array_pad(array_slice($cells, 0, count($header)), count($header), ''));
            $row = array_combine($header, $cells);
            $rows[] = ['line' => $line, 'id' => $row['terminal_id'], 'time' => $row['time'], 'type' => strtolower($row['type'] ?? '')];
            if (count($rows) > self::MAX_ROWS) {
                fclose($handle);
                $this->refuse('At most '.self::MAX_ROWS.' punches in one file. Split it into smaller files.');
            }
        }
        fclose($handle);
        if (! $rows) {
            $this->refuse('The file has no punches.');
        }

        return $rows;
    }

    /**
     * What would happen to each row now. Asked again when importing, because links and closed months can change in between.
     *
     * @return array<int, array{line: int, id: string, time: string, type: string, result: string, message: string, employee: ?Employee, date: ?string, at: ?Carbon}>
     */
    public function check(AttendanceImport $import): array
    {
        $device = $import->device;
        $links = AttendanceDeviceUser::withoutGlobalScopes()->with('employee')->where('attendance_device_id', $device->id)->get()->keyBy('terminal_id');
        $times = collect($import->rows ?? [])->map(fn ($r) => $this->time($r['time'], $device->timezone))->filter();
        $known = AttendanceEvent::withoutGlobalScopes()->where('attendance_device_id', $device->id)->whereBetween('at', [$times->min(), $times->max()])->get(['employee_id', 'at'])
            ->mapWithKeys(fn ($e) => [$e->employee_id.'|'.$e->at->format('Y-m-d H:i:s') => true])->all();
        $closed = $this->periods->closed($import->company_id);
        $zones = [];
        $out = [];
        foreach ($import->rows ?? [] as $row) {
            $employee = $links->get($row['id'])?->employee;
            $at = $this->time($row['time'], $device->timezone);
            $date = null;
            if ($employee && $at) {
                $zones[$employee->id] ??= $this->counter->scheduleFor($employee, $at)->timezone;
                $date = $at->copy()->setTimezone($zones[$employee->id])->toDateString();
            }
            $key = $employee && $at ? $employee->id.'|'.$at->format('Y-m-d H:i:s') : '';
            $error = match (true) {
                ! $at => 'The time must look like 2026-12-21 09:05',
                $at->gt(now()) => 'This time is in the future',
                ! in_array($row['type'], ['', 'in', 'break', 'resume', 'out'], true) => 'The type must be in, break, resume, out or empty',
                ! $employee => 'This terminal ID is not linked to an employee',
                $employee->archived_at !== null => 'This employee is archived',
                $employee->join_date && $date < $employee->join_date->toDateString() => 'Before their first working day',
                in_array(substr($date, 0, 7), $closed, true) => 'This month is closed',
                default => null,
            };
            $out[] = $row + ['result' => $error ? 'error' : (isset($known[$key]) ? 'duplicate' : 'new'), 'message' => $error ?? '', 'employee' => $employee, 'date' => $date, 'at' => $at];
            if (! $error) {
                $known[$key] = true;
            }
        }

        return $out;
    }

    /** @return array{added: int, duplicates: int, refused: int} */
    public function import(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $import = AttendanceImport::lockForUpdate()->findOrFail($id);
            abort_unless($import->status === 'preview', 409, 'This file was already imported or cancelled.');
            $rows = collect($this->check($import));
            $new = $rows->where('result', 'new');
            if ($new->isNotEmpty()) {
                $dates = $new->pluck('date');
                $added = 0;
                foreach ($new->chunk(500) as $some) {
                    $added += AttendanceEvent::withoutGlobalScopes()->insertOrIgnore($some->map(fn ($r) => ['company_id' => $import->company_id, 'employee_id' => $r['employee']->id, 'work_date' => $r['date'],
                        'kind' => $r['type'] ?: 'scan', 'at' => $r['at']->format('Y-m-d H:i:s'), 'mode' => 'office', 'source' => 'device', 'attendance_device_id' => $import->attendance_device_id,
                        'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()])->values()->all());
                }
                $this->days->rebuild($new->pluck('employee')->unique('id')->values(), $dates->min(), $dates->max());
            }
            $result = ['added' => $added ?? 0, 'duplicates' => $rows->count() - $rows->where('result', 'error')->count() - ($added ?? 0), 'refused' => $rows->where('result', 'error')->count()];
            $import->update($result + ['status' => 'completed', 'rows' => null]);
            AuditLog::record('Terminal punches imported', 'Attendance', $import->device->name, ['file' => $import->file_name] + $result);

            return $result;
        });
    }

    /** The time on the terminal's clock, as UTC. */
    private function time(string $value, string $zone): ?Carbon
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $at = \DateTimeImmutable::createFromFormat('!'.$format, $value, new \DateTimeZone($zone));
            if ($at && $at->format($format) === $value) {
                return Carbon::instance($at)->utc();
            }
        }

        return null;
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['file' => $why]);
    }
}
