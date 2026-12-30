<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\Position;
use App\Rules\PersonName;
use App\Support\RequiresPermission;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;

class Imports extends Component
{
    use WithFileUploads;

    public const COLUMNS = ['name', 'work_email', 'department', 'position', 'join_date', 'work_country', 'office_city', 'employment_type'];

    public $file = null;

    public ?int $batchId = null;

    public function template()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['Jane Doe', 'jane.doe@example.com', 'Engineering', 'QA Engineer', now()->addMonth()->format('Y-m-d'), Employee::COUNTRIES[0], 'City', Employee::EMPLOYMENT_TYPES[0]]);
            fclose($out);
        }, 'employee-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    #[RequiresPermission('imports.create')]
    public function readFile(): void
    {
        $this->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']], ['file.max' => 'The file must be 2 MB or smaller.']);

        $handle = fopen($this->file->getRealPath(), 'r');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($handle, escape: '') ?: []);
        $missing = array_diff(self::COLUMNS, $header);
        if ($missing) {
            fclose($handle);
            $this->addError('file', 'Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected format.');

            return;
        }

        $departments = Department::where('is_active', true)->get()->keyBy(fn ($d) => mb_strtolower($d->name));
        $positions = Position::where('is_active', true)->get();
        $existing = Employee::withArchived()->pluck('work_email')->map(fn ($e) => strtolower($e))->flip();
        $seen = [];
        $rows = [];

        while (($line = fgetcsv($handle, escape: '')) !== false && count($rows) < 500) {
            if (count(array_filter($line, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($line, 0, count($header)), count($header), ''));
            $r = array_map(fn ($v) => trim((string) $v), $r);
            $errors = [];

            $email = strtolower($r['work_email']);
            if ($r['name'] === '') {
                $errors[] = 'Name is required';
            } elseif (! PersonName::passes($r['name'])) {
                $errors[] = 'Name may only contain letters, spaces, hyphens, apostrophes and full stops';
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Work email is not valid';
            } elseif (isset($existing[$email]) || isset($seen[$email])) {
                $errors[] = 'Work email already exists';
            }
            $seen[$email] = true;

            $dept = $departments[mb_strtolower($r['department'])] ?? null;
            $pos = $dept ? $positions->first(fn ($p) => $p->department_id === $dept->id && mb_strtolower($p->name) === mb_strtolower($r['position'])) : null;
            if (! $dept) {
                $errors[] = 'Department "'.$r['department'].'" is not in master data';
            } elseif (! $pos) {
                $errors[] = 'Position "'.$r['position'].'" does not belong to '.$dept->name;
            }
            $date = \DateTime::createFromFormat('Y-m-d', $r['join_date']);
            if (! $date || $date->format('Y-m-d') !== $r['join_date']) {
                $errors[] = 'Join date must be YYYY-MM-DD';
            }
            if (! in_array($r['work_country'], Employee::COUNTRIES, true)) {
                $errors[] = 'Work country must be one of: '.implode(', ', Employee::COUNTRIES);
            }
            if ($r['office_city'] === '') {
                $errors[] = 'Office city is required';
            } elseif (($cities = Employee::citiesFor($r['work_country'])) && ! in_array($r['office_city'], $cities, true)) {
                $errors[] = 'Office city for '.$r['work_country'].' must be one of: '.implode(', ', $cities);
            }
            if (! in_array($r['employment_type'], Employee::EMPLOYMENT_TYPES, true)) {
                $errors[] = 'Employment type must be one of: '.implode(', ', Employee::EMPLOYMENT_TYPES);
            }

            $rows[] = ['data' => $r + ['department_id' => $dept?->id, 'position_id' => $pos?->id], 'errors' => $errors];
        }
        fclose($handle);

        $batch = ImportBatch::create([
            'company_id' => auth()->user()->company_id, 'created_by' => auth()->id(), 'file_name' => $this->file->getClientOriginalName(),
            'valid_rows' => collect($rows)->where('errors', [])->count(),
            'error_rows' => collect($rows)->filter(fn ($r) => $r['errors'])->count(),
            'status' => 'preview', 'rows' => $rows,
        ]);
        $this->batchId = $batch->id;
        $this->reset('file');
    }

    public function select(int $id): void
    {
        $this->batchId = ImportBatch::findOrFail($id)->id;
    }

    #[RequiresPermission('imports.create')]
    public function cancel(int $id): void
    {
        $batch = ImportBatch::where('status', 'preview')->findOrFail($id);
        $batch->update(['status' => 'cancelled']);
        $this->batchId = null;
    }

    /** Import only the valid rows; rows with errors are skipped and stay listed in the batch. */
    #[RequiresPermission('imports.create')]
    public function confirm(int $id): void
    {
        $batch = ImportBatch::where('status', 'preview')->findOrFail($id);
        $companyId = auth()->user()->company_id;
        $created = 0;

        DB::transaction(function () use ($batch, $companyId, &$created) {
            foreach ($batch->rows as $row) {
                if ($row['errors']) {
                    continue;
                }
                $d = $row['data'];
                Employee::create([
                    'employee_code' => Employee::nextCode($companyId), 'display_name' => $d['name'],
                    'first_name' => explode(' ', $d['name'], 2)[0], 'last_name' => explode(' ', $d['name'], 2)[1] ?? '', 'work_email' => strtolower($d['work_email']),
                    'department_id' => $d['department_id'], 'position_id' => $d['position_id'], 'join_date' => $d['join_date'],
                    'work_country' => $d['work_country'], 'office_city' => $d['office_city'], 'employment_type' => $d['employment_type'],
                    'work_arrangement' => 'Office', 'profile_deadline_days' => 5,
                    'status' => $d['join_date'] > now()->toDateString() ? 'pre_join' : 'active',
                ]);
                $created++;
            }
            $batch->update(['status' => 'completed']);
        });

        AuditLog::record('Employee import completed', 'Import', $batch->file_name, ['employees created' => $created, 'rows skipped' => $batch->error_rows]);
        session()->flash('status', $created.' employee(s) imported. Rows with errors were skipped.');
    }

    public function render()
    {
        return view('livewire.imports', [
            'batches' => ImportBatch::latest()->limit(15)->get(),
            'batch' => $this->batchId ? ImportBatch::find($this->batchId) : null,
        ]);
    }
}
