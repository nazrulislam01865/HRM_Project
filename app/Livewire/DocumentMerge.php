<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentCategory;
use App\Models\Employee;
use App\Models\HrDocument;
use App\Services\DocumentService;
use App\Support\DocxWriter;
use App\Support\SimpleXlsx;
use App\Support\WordMerge;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Merge Word Template: HR uploads a .docx with {{placeholders}}, fills the values by hand for one
 * employee or from an Excel sheet (one row per employee), previews the result and assigns the
 * generated Word files. Opened from the Document Library and the template builder.
 */
class DocumentMerge extends Component
{
    use WithFileUploads;

    private const SAMPLE_KEYS = ['employee_name', 'job_title', 'offered_salary', 'currency', 'pay_frequency', 'start_date'];

    public bool $open = false;

    public $wordFile = null;

    /** @var array<int, string> placeholders found in the Word file */
    public array $keys = [];

    public string $title = '';

    public string $category = '';

    public string $mode = 'manual';

    public ?int $employeeId = null;

    /** @var array<string, string> */
    public array $values = [];

    public $excelFile = null;

    /** @var array<int, array{employee_id: int, values: array<string, string>}> rows read from Excel */
    public array $rows = [];

    public string $dueDate = '';

    /** @var array<int, array{employee_id: int, name: string, code: string, text: string}> */
    public array $previews = [];

    #[On('open-merge')]
    public function show(): void
    {
        $this->resetErrorBag();
        $this->open = true;
        $this->dueDate = $this->dueDate ?: now()->addDays(7)->toDateString();
    }

    public function close(): void
    {
        $this->reset();
    }

    public function updatedWordFile(): void
    {
        $this->previews = [];
        $this->validateOnly('wordFile', ['wordFile' => ['required', 'file', 'mimes:docx', 'max:10240']], [], ['wordFile' => 'Word template']);
        try {
            $this->keys = WordMerge::keys($this->wordFile->getRealPath());
        } catch (\Throwable) {
            $this->keys = [];
            throw ValidationException::withMessages(['wordFile' => 'This Word file could not be read. Save it as .docx and try again.']);
        }
        if (! $this->keys) {
            throw ValidationException::withMessages(['wordFile' => 'No placeholders found. Write them in the Word file like {{employee_name}}.']);
        }
        $this->title = Str::headline(pathinfo($this->wordFile->getClientOriginalName(), PATHINFO_FILENAME));
        $this->category = $this->category ?: $this->defaultCategory();
        $this->fillFromEmployee();
        $this->rows = [];
        $this->excelFile = null;
    }

    public function updatedEmployeeId(): void
    {
        $this->previews = [];
        $this->fillFromEmployee();
    }

    public function updatedMode(): void
    {
        $this->previews = [];
        $this->resetErrorBag();
    }

    public function updatedValues(): void
    {
        $this->previews = [];
    }

    public function updatedExcelFile(): void
    {
        $this->previews = [];
        $this->rows = [];
        $this->validateOnly('excelFile', ['excelFile' => ['required', 'file', 'mimes:xlsx', 'max:10240']], [], ['excelFile' => 'Excel workbook']);
        try {
            $sheet = SimpleXlsx::read($this->excelFile->getRealPath());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['excelFile' => 'This Excel file could not be read. Save it as .xlsx and try again.']);
        }
        $header = array_map(fn ($h) => DocumentService::normalize((string) $h), array_shift($sheet) ?? []);
        $codeColumn = array_search('employee_code', $header, true);
        if ($codeColumn === false) {
            throw ValidationException::withMessages(['excelFile' => 'The first row needs an employee_code column (for example EMP-002).']);
        }
        if (! $sheet) {
            throw ValidationException::withMessages(['excelFile' => 'The workbook has no rows under the header.']);
        }
        $employees = Employee::whereIn('employee_code', array_column($sheet, $codeColumn))->get()->keyBy(fn ($e) => strtoupper($e->employee_code));
        $errors = [];
        foreach ($sheet as $i => $row) {
            $code = strtoupper(trim($row[$codeColumn] ?? ''));
            $employee = $employees[$code] ?? null;
            if (! $employee) {
                $errors[] = 'Row '.($i + 2).': no employee with code “'.($code ?: 'blank').'”.';

                continue;
            }
            $values = app(DocumentService::class)->defaults($employee, $this->keys);
            foreach ($header as $c => $key) {
                if (in_array($key, $this->keys, true) && trim($row[$c] ?? '') !== '') {
                    $values[$key] = trim($row[$c]);
                }
            }
            $this->rows[] = ['employee_id' => $employee->id, 'values' => $values];
        }
        if ($errors) {
            $this->rows = [];
            throw ValidationException::withMessages(['excelFile' => implode(' ', array_slice($errors, 0, 5))]);
        }
    }

    #[\App\Support\RequiresPermission('assign.create')]
    public function generatePreview(): void
    {
        $this->previews = [];
        $path = $this->wordFile?->getRealPath();
        foreach ($this->documents() as $doc) {
            $employee = Employee::find($doc['employee_id']);
            $this->previews[] = [
                'employee_id' => $employee->id, 'name' => $employee->display_name, 'code' => $employee->employee_code,
                'text' => WordMerge::previewText($path, $doc['values']),
            ];
        }
    }

    public function downloadGenerated(int $index)
    {
        $doc = $this->documents()[$index] ?? abort(404);
        $employee = Employee::findOrFail($doc['employee_id']);
        $bytes = WordMerge::fill($this->wordFile->getRealPath(), $doc['values']);

        return response()->streamDownload(fn () => print ($bytes), $this->fileName($employee), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    #[\App\Support\RequiresPermission('assign.create')]
    public function assignGenerated()
    {
        $docs = $this->documents();
        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(DocumentCategory::activeNames())],
            'dueDate' => ['required', 'date', 'after_or_equal:today'],
        ], ['dueDate.after_or_equal' => 'The due date cannot be in the past.'], ['title' => 'document title', 'category' => 'category / type', 'dueDate' => 'due date']);

        $folder = 'hr-documents/'.auth()->user()->company_id;
        $template = HrDocument::create([
            'title' => trim($this->title), 'category' => $this->category, 'version' => '1.0', 'status' => 'active', 'source' => 'file',
            'is_html' => false, 'file_path' => $this->wordFile->store($folder, 'local'),
            'file_name' => $this->wordFile->getClientOriginalName(), 'updated_by' => auth()->id(),
        ]);
        AuditLog::record('Word template merged', 'HrDocument', $template->title.' ('.count($docs).' '.Str::plural('document', count($docs)).')');

        $service = app(DocumentService::class);
        $created = $mailed = 0;
        foreach ($docs as $doc) {
            $employee = Employee::with('user')->findOrFail($doc['employee_id']);
            $path = $folder.'/merged/'.Str::uuid().'.docx';
            Storage::disk('local')->put($path, WordMerge::fill($this->wordFile->getRealPath(), $doc['values']));
            [$assignment, $sent] = $service->assign($template, $employee, null, null, [
                'due_at' => $this->dueDate, 'file_path' => $path, 'file_name' => $this->fileName($employee), 'values' => $doc['values'],
            ]);
            $created += $assignment ? 1 : 0;
            $mailed += $sent ? 1 : 0;
        }

        session()->flash('status', "Assigned “{$template->title}” to {$created} ".Str::plural('employee', $created).", {$mailed} ".Str::plural('email', $mailed).' delivered.');

        return $this->redirectRoute('documents.tracking', navigate: true);
    }

    public function sampleWord()
    {
        $html = '<p>Dear {{employee_name}},</p>'
            .'<p>We are pleased to offer you the position of {{job_title}}.</p>'
            .'<p>Offered salary: {{offered_salary}} {{currency}} per {{pay_frequency}}.</p>'
            .'<p>Expected start date: {{start_date}}.</p>'
            .'<p>Please review the offer, add any comments, and acknowledge it in HR Documents.</p>';
        $company = auth()->user()->company?->name ?? config('app.name');
        $service = app(\App\Services\DocumentService::class);
        $brand = $service->brand(null);
        $bytes = DocxWriter::make(strtoupper($company).'  |  OFFER LETTER', 'Offer Letter', $html, '', $brand + ['footer' => $service->fillFooter(null, ['company_name' => $brand['name']], 'Offer Letter')]);

        return response()->streamDownload(fn () => print ($bytes), 'offer-letter-template.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    public function sampleExcel()
    {
        $keys = $this->keys ?: self::SAMPLE_KEYS;
        $rows = [array_merge(['employee_code'], $keys)];
        foreach (Employee::orderBy('employee_code')->limit(2)->get() as $employee) {
            $defaults = app(DocumentService::class)->defaults($employee, $keys);
            $rows[] = array_merge([$employee->employee_code], array_map(fn ($k) => $defaults[$k] ?: '', $keys));
        }
        $bytes = SimpleXlsx::write($rows);

        return response()->streamDownload(fn () => print ($bytes), 'merge-data.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return array<int, array{employee_id: int, values: array<string, string>}> validated documents to generate */
    private function documents(): array
    {
        if (! $this->wordFile || ! $this->keys) {
            throw ValidationException::withMessages(['wordFile' => 'Upload a Word template (.docx) first.']);
        }
        $service = app(DocumentService::class);
        if ($this->mode === 'excel') {
            if (! $this->rows) {
                throw ValidationException::withMessages(['excelFile' => 'Upload an Excel workbook (.xlsx) with one row per employee.']);
            }
            foreach ($this->rows as $i => $row) {
                foreach ($this->keys as $key) {
                    if (trim((string) ($row['values'][$key] ?? '')) === '') {
                        throw ValidationException::withMessages(['excelFile' => 'Row '.($i + 2).' has no value for '.$service->label($key).'.']);
                    }
                }
            }

            return $this->rows;
        }

        $this->validate(['employeeId' => ['required', Rule::exists('employees', 'id')->where('company_id', auth()->user()->company_id)]],
            ['employeeId.required' => 'Choose the employee to assign to.']);
        $errors = [];
        foreach ($this->keys as $key) {
            if (trim((string) ($this->values[$key] ?? '')) === '') {
                $errors['values.'.$key] = 'Enter '.$service->label($key).'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [['employee_id' => $this->employeeId, 'values' => array_map('trim', array_intersect_key($this->values, array_flip($this->keys)))]];
    }

    private function fillFromEmployee(): void
    {
        $employee = $this->employeeId ? Employee::find($this->employeeId) : null;
        $defaults = $employee ? app(DocumentService::class)->defaults($employee, $this->keys) : [];
        $this->values = collect($this->keys)->mapWithKeys(fn ($k) => [$k => ($defaults[$k] ?? '') !== '' ? $defaults[$k] : ($this->values[$k] ?? '')])->all();
    }

    private function defaultCategory(): string
    {
        $names = DocumentCategory::activeNames();

        return collect($names)->first(fn ($n) => str_contains(strtolower($n), 'offer')) ?? ($names[0] ?? '');
    }

    private function fileName(Employee $employee): string
    {
        return Str::slug(($this->title ?: 'document').' '.$employee->employee_code).'.docx';
    }

    public function render()
    {
        $service = app(DocumentService::class);

        return view('livewire.document-merge', [
            'employees' => $this->open ? Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']) : collect(),
            'categories' => $this->open ? DocumentCategory::activeNames() : [],
            'labels' => collect($this->keys)->mapWithKeys(fn ($k) => [$k => $service->label($k)])->all(),
            'dateKeys' => array_values(array_filter($this->keys, [DocumentService::class, 'isDate'])),
        ]);
    }
}
