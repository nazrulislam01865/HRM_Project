<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\HrDocument;
use App\Models\EmployeeDocument;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class DocumentLibrary extends Component
{
    use WithFileUploads;

    public ?int $editingId = null;

    public string $title = '';

    public string $category = 'Offer letter';

    public string $version = '1.0';

    public string $source = 'text';

    public string $content = '';

    public $file = null;

    public ?int $assigningId = null;

    /** @var array<int, int|string> */
    public array $employeeIds = [];

    public bool $showArchived = false;

    /** Active document types from master data, plus the type a template being edited already has. */
    private function categoryChoices(): array
    {
        $names = \App\Models\DocumentCategory::activeNames();
        if ($this->editingId && $this->category && ! in_array($this->category, $names, true)) {
            $names[] = $this->category;
        }

        return $names;
    }

    public function edit(int $id): void
    {
        $doc = HrDocument::findOrFail($id);
        $this->editingId = $doc->id;
        $this->title = $doc->title;
        $this->category = $doc->category;
        $this->version = $doc->version;
        $this->source = $doc->source;
        $this->content = (string) $doc->content;
        $this->file = null;
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'title', 'content', 'file');
        $this->category = 'Offer letter';
        $this->version = '1.0';
        $this->source = 'text';
        $this->resetValidation();
    }

    public function save(): void
    {
        $existing = $this->editingId ? HrDocument::findOrFail($this->editingId) : null;

        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in($this->categoryChoices())],
            'version' => ['required', 'string', 'max:20'],
            'source' => ['required', Rule::in(['text', 'file'])],
            'content' => [$this->source === 'text' ? 'required' : 'nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx', 'max:10240'],
        ]);

        if ($this->source === 'file' && ! $this->file && ! $existing?->file_path) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF or DOCX file.']);
        }

        $data = [
            'title' => trim($this->title), 'category' => $this->category, 'version' => trim($this->version),
            'source' => $this->source, 'content' => $this->source === 'text' ? $this->content : null,
            'updated_by' => auth()->id(),
        ];
        if ($this->source === 'file') {
            if ($this->file) {
                $data['file_path'] = $this->file->store('hr-documents/'.auth()->user()->company_id, 'local');
                $data['file_name'] = $this->file->getClientOriginalName();
            }
        } else {
            $data['file_path'] = null;
            $data['file_name'] = null;
        }

        $existing ? $existing->update($data) : HrDocument::create($data);
        $this->cancel();
        session()->flash('status', 'Template saved. Employees who already received an older version keep that version.');
    }

    public function toggleArchive(int $id): void
    {
        $doc = HrDocument::findOrFail($id);
        $doc->update(['archived_at' => $doc->archived_at ? null : now()]);
    }

    public string $step = 'select';

    /** The wording for this assignment only; the library template is never changed. */
    public string $draft = '';

    public ?int $lastDefaultsFor = null;

    public ?int $previewEmployeeId = null;

    /** @var array<string, string> placeholder values HR can edit before assigning */
    public array $values = [];

    public function startAssign(int $id): void
    {
        $this->assigningId = HrDocument::whereNull('archived_at')->findOrFail($id)->id;
        $this->employeeIds = [];
        $this->step = 'select';
        $this->values = [];
    }

    public function cancelAssign(): void
    {
        $this->reset('assigningId', 'employeeIds', 'previewEmployeeId', 'values');
        $this->step = 'select';
    }

    public function preview(): void
    {
        $this->validateSelection();
        $this->previewEmployeeId = (int) $this->employeeIds[0];
        $this->draft = (string) HrDocument::findOrFail($this->assigningId)->content;
        $this->values = [];
        $this->loadValues();
        $this->step = 'preview';
    }

    public function updatedPreviewEmployeeId(): void
    {
        $this->loadValues(keepTyped: true);
    }

    /** HR edited the wording: new {{tags}} get fields, removed ones disappear, typed values stay. */
    public function updatedDraft(): void
    {
        $this->loadValues(keepTyped: true);
    }

    public function resetDraft(): void
    {
        $this->draft = (string) HrDocument::findOrFail($this->assigningId)->content;
        $this->loadValues(keepTyped: true);
    }

    public function backToSelect(): void
    {
        $this->step = 'select';
    }

    private function loadValues(bool $keepTyped = false): void
    {
        $doc = HrDocument::findOrFail($this->assigningId);
        $service = app(DocumentService::class);
        $keys = $service->keys($doc->source === 'text' ? $this->draft : '');
        $defaults = $service->defaults(Employee::findOrFail($this->previewEmployeeId), $keys);

        // Keep what HR already typed (values that differ from the previous employee's defaults).
        $typed = [];
        if ($keepTyped && $this->values) {
            $old = $service->defaults(Employee::findOrFail($this->lastDefaultsFor ?? $this->previewEmployeeId), array_keys($this->values));
            foreach ($this->values as $k => $v) {
                if (trim((string) $v) !== trim((string) ($old[$k] ?? ''))) {
                    $typed[$k] = $v;
                }
            }
        }
        $this->values = $typed + $defaults;
        $this->lastDefaultsFor = $this->previewEmployeeId;
    }

    private function validateSelection(): void
    {
        $companyId = auth()->user()->company_id;
        $this->validate([
            'employeeIds' => ['required', 'array', 'min:1'],
            'employeeIds.*' => [Rule::exists('employees', 'id')->where('company_id', $companyId)],
        ], ['employeeIds.required' => 'Select at least one employee.', 'employeeIds.min' => 'Select at least one employee.']);
    }

    public function assign(): void
    {
        $this->validateSelection();
        $service = app(DocumentService::class);
        $doc = HrDocument::whereNull('archived_at')->findOrFail($this->assigningId);

        // Anything HR changed from the preview employee's own data is applied to everyone selected.
        $defaults = $service->defaults(Employee::findOrFail($this->previewEmployeeId ?? (int) $this->employeeIds[0]), array_keys($this->values));
        $overrides = collect($this->values)
            ->filter(fn ($v, $k) => trim((string) $v) !== trim((string) ($defaults[$k] ?? '')))
            ->all();
        $text = $this->step === 'preview' && $doc->source === 'text' ? $this->draft : null;
        if ($text !== null && trim($text) === '') {
            $this->addError('draft', 'The document text cannot be empty.');

            return;
        }

        $count = 0;
        $mailed = 0;
        foreach (Employee::with('user')->whereIn('id', $this->employeeIds)->get() as $employee) {
            [$assignment, $sent] = $service->assign($doc, $employee, $overrides, $text);
            if ($assignment) {
                $count++;
                $mailed += $sent ? 1 : 0;
            }
        }

        $this->cancelAssign();
        session()->flash('status', "$count assignment(s) created, $mailed email(s) sent. Employees who already had it were skipped.");
    }

    public function resend(int $id): void
    {
        $assignment = EmployeeDocument::with('employee')->findOrFail($id);
        $sent = app(DocumentService::class)->email($assignment, $assignment->employee);
        session()->flash('status', $sent ? 'Email sent again.' : 'The email could not be sent. Check the mail settings.');
    }

    public function downloadPreview()
    {
        $doc = HrDocument::findOrFail($this->assigningId);
        if ($doc->source === 'file') {
            return Storage::disk('local')->download($doc->file_path, $doc->file_name);
        }
        $service = app(DocumentService::class);
        $bytes = $service->pdf($doc->title, $doc->version, $service->fill($this->draft, $this->values), Employee::findOrFail($this->previewEmployeeId));

        return response()->streamDownload(fn () => print($bytes), Str::slug($doc->title).'-preview.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function downloadTemplate(int $id)
    {
        $doc = HrDocument::findOrFail($id);
        if ($doc->source === 'file') {
            return Storage::disk('local')->download($doc->file_path, $doc->file_name);
        }
        $employee = new Employee(['display_name' => 'Employee name', 'employee_code' => '—']);
        $bytes = app(DocumentService::class)->pdf($doc->title, $doc->version, (string) $doc->content, $employee);

        return response()->streamDownload(fn () => print($bytes), Str::slug($doc->title).'-template.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function render()
    {
        return view('livewire.document-library', [
            'documents' => HrDocument::with('updater')
                ->when(! $this->showArchived, fn ($q) => $q->whereNull('archived_at'))
                ->orderBy('title')->get(),
            'employees' => $this->assigningId ? Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']) : collect(),
            'assigning' => $this->assigningId ? HrDocument::find($this->assigningId) : null,
            'previewHtml' => $this->step === 'preview' && $this->assigningId && ($d = HrDocument::find($this->assigningId))?->source === 'text'
                ? app(DocumentService::class)->previewHtml($this->draft, $this->values) : null,
            'previewEmployees' => $this->step === 'preview' ? Employee::whereIn('id', $this->employeeIds)->orderBy('display_name')->get(['id', 'display_name', 'employee_code']) : collect(),
            'categories' => $this->categoryChoices(),
            'tracking' => \App\Models\EmployeeDocument::with('employee')->latest('assigned_at')->limit(30)->get(),
        ]);
    }
}
