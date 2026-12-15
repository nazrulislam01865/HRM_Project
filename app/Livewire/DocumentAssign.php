<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\HrDocument;
use App\Services\DocumentService;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Assign a template to employees: capture variable values, set the signing workflow, preview live. */
class DocumentAssign extends Component
{
    #[Url(as: 'template', except: null)]
    public ?int $templateId = null;

    /** @var array<int, int> */
    public array $employeeIds = [];

    public string $employeeSearch = '';

    public ?int $previewEmployeeId = null;

    /** @var array<string, string> what each variable will print as (for the preview employee) */
    public array $values = [];

    /** Employee whose record the current $values defaults came from. */
    public ?int $defaultsFor = null;

    public bool $requireSignature = true;

    public string $dueDate = '';

    public bool $remind = true;

    /** Wording rewritten for this assignment only (HTML); null = use the template as it is. */
    public ?string $wording = null;

    public function mount(): void
    {
        $draftId = request()->integer('draft');
        if ($draftId && ($draft = EmployeeDocument::where('status', 'draft')->find($draftId))) {
            $this->templateId = $draft->hr_document_id;
            $this->employeeIds = [$draft->employee_id];
            $this->previewEmployeeId = $draft->employee_id;
            $this->requireSignature = $draft->requires_signature;
            $this->dueDate = $draft->due_at?->format('Y-m-d') ?? '';
            $this->remind = $draft->remind_before_due;
            $this->wording = $draft->values['__wording'] ?? null;
            $this->loadValues();
            $this->values = array_merge($this->values, array_intersect_key((array) $draft->values, $this->values));

            return;
        }
        if ($employee = request()->integer('employee')) {
            if (Employee::whereKey($employee)->exists()) {
                $this->addEmployee($employee);
            }
        }
        if ($this->templateId && ! HrDocument::assignable()->whereKey($this->templateId)->exists()) {
            $this->templateId = null;
        }
        $this->dueDate = now()->addDays(10)->format('Y-m-d');
        $this->loadValues();
    }

    private function template(): ?HrDocument
    {
        return $this->templateId ? HrDocument::assignable()->find($this->templateId) : null;
    }

    public function updatedTemplateId(): void
    {
        $this->values = [];
        $this->wording = null;
        $this->resetValidation();
        $this->loadValues();
    }

    public function addEmployee(int $id): void
    {
        $employee = Employee::findOrFail($id);
        if (! in_array($employee->id, $this->employeeIds, true)) {
            $this->employeeIds[] = $employee->id;
        }
        $this->employeeSearch = '';
        if (! $this->previewEmployeeId) {
            $this->previewEmployeeId = $employee->id;
            $this->loadValues(true);
        }
        $this->resetValidation('employeeIds');
    }

    public function addFirstMatch(): void
    {
        if ($first = $this->matches()->first()) {
            $this->addEmployee($first->id);
        }
    }

    public function removeEmployee(int $id): void
    {
        $this->employeeIds = array_values(array_filter($this->employeeIds, fn ($e) => (int) $e !== $id));
        if ($this->previewEmployeeId === $id) {
            $this->previewEmployeeId = $this->employeeIds[0] ?? null;
            $this->loadValues(true);
        }
    }

    public function updatedPreviewEmployeeId(): void
    {
        $this->loadValues(true);
    }

    /** Edit the wording for this assignment only; the library template stays as it is. */
    public function customizeWording(): void
    {
        $template = $this->template();
        if ($template?->source === 'text') {
            $this->wording = $template->is_html ? SafeHtml::clean($template->content) : SafeHtml::fromText($template->content);
        }
    }

    public function resetWording(): void
    {
        $this->wording = null;
        $this->loadValues(true);
    }

    /** New {{tags}} typed into the wording get fields; removed ones disappear; typed values stay. */
    public function updatedWording(): void
    {
        $this->loadValues(true);
    }

    private function source(?HrDocument $template): string
    {
        return $this->wording ?? (string) $template?->content;
    }

    /** Fill each variable from the employee's record; keep anything HR already typed. */
    private function loadValues(bool $keepTyped = false): void
    {
        $template = $this->template();
        $service = app(DocumentService::class);
        $keys = $template?->source === 'text' ? $service->keys($this->source($template)) : [];

        $typed = [];
        if ($keepTyped && $this->values) {
            $old = $this->defaultsFor && ($e = Employee::find($this->defaultsFor)) ? $service->defaults($e, array_keys($this->values)) : [];
            foreach ($this->values as $k => $v) {
                if (trim((string) $v) !== trim((string) ($old[$k] ?? ''))) {
                    $typed[$k] = $v;
                }
            }
        }

        $employee = $this->previewEmployeeId ? Employee::find($this->previewEmployeeId) : null;
        $defaults = $employee ? $service->defaults($employee, $keys) : array_fill_keys($keys, '');
        $this->values = array_intersect_key($typed, $defaults) + $defaults;
        $this->defaultsFor = $employee?->id;
    }

    /** Values HR changed or typed, applied to every selected employee; the rest come from each person's record. */
    private function overrides(): array
    {
        $employee = $this->previewEmployeeId ? Employee::find($this->previewEmployeeId) : null;
        $defaults = $employee ? app(DocumentService::class)->defaults($employee, array_keys($this->values)) : [];

        return collect($this->values)->filter(fn ($v, $k) => trim((string) $v) !== trim((string) ($defaults[$k] ?? '')))->all();
    }

    private function validateForm(bool $sending): HrDocument
    {
        $companyId = auth()->user()->company_id;
        $this->validate([
            'templateId' => ['required', Rule::exists('hr_documents', 'id')->where('company_id', $companyId)->whereNull('archived_at')->where('status', 'active')],
            'employeeIds' => ['required', 'array', 'min:1'],
            'employeeIds.*' => [Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'dueDate' => [$sending ? 'required' : 'nullable', 'date', 'after_or_equal:today'],
        ], [
            'templateId.required' => 'Select a document template.',
            'employeeIds.required' => 'Select at least one employee.',
            'employeeIds.min' => 'Select at least one employee.',
            'dueDate.after_or_equal' => 'The due date cannot be in the past.',
        ], ['dueDate' => 'due date']);

        $template = $this->template();

        if ($sending) {
            // Every variable must have a value for every person before the document goes out.
            $service = app(DocumentService::class);
            $overrides = $this->overrides();
            $errors = [];
            foreach (Employee::whereIn('id', $this->employeeIds)->get() as $employee) {
                $effective = $overrides + $service->defaults($employee, array_keys($this->values));
                foreach ($effective as $key => $value) {
                    if (trim((string) $value) === '' && ! isset($errors['values.'.$key])) {
                        $errors['values.'.$key] = $employee->id === $this->previewEmployeeId || count($this->employeeIds) === 1
                            ? 'Enter a value for '.$service->label($key).'.'
                            : $service->label($key).' is missing for '.$employee->display_name.'. Enter it here to use the same value for everyone.';
                    }
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }

        return $template;
    }

    public function saveDraft()
    {
        return $this->store('draft');
    }

    public function send()
    {
        return $this->store('sent');
    }

    private function store(string $status)
    {
        $template = $this->validateForm($status === 'sent');
        $service = app(DocumentService::class);
        $options = [
            'status' => $status,
            'due_at' => $this->dueDate ?: null,
            'requires_signature' => $this->requireSignature,
            'remind_before_due' => $this->remind && $this->dueDate !== '',
        ] + ($this->wording !== null ? ['is_html' => true] : []);
        $text = $this->wording !== null ? SafeHtml::clean($this->wording) : null;
        if ($text !== null && trim(strip_tags($text)) === '') {
            throw ValidationException::withMessages(['wording' => 'The document text cannot be empty.']);
        }
        $overrides = $this->overrides();

        $created = $mailed = $skipped = 0;
        foreach (Employee::with('user')->whereIn('id', $this->employeeIds)->get() as $employee) {
            [$assignment, $sent] = $service->assign($template, $employee, $overrides, $text, $options);
            if ($assignment && $status === 'draft' && $text !== null) {
                // Keep the unfilled wording so the draft can be continued later.
                $assignment->update(['values' => ['__wording' => $text] + (array) $assignment->values]);
            }
            $assignment ? $created++ : $skipped++;
            $mailed += $sent ? 1 : 0;
        }

        $skippedNote = $skipped ? " {$skipped} already had it and were skipped." : '';
        session()->flash('status', $status === 'draft'
            ? "Saved {$created} draft ".Str::plural('assignment', $created).'. Nothing was sent.'.$skippedNote
            : "Sent “{$template->title}” to {$created} ".Str::plural('employee', $created).", {$mailed} ".Str::plural('email', $mailed).' delivered.'.$skippedNote);

        return $this->redirectRoute('documents.tracking', $status === 'draft' ? ['tab' => 'drafts'] : [], navigate: true);
    }

    public function downloadDocx()
    {
        $template = $this->template();
        abort_unless($template, 404);
        if ($template->source === 'file') {
            return Storage::disk('local')->download($template->file_path, $template->file_name);
        }
        $service = app(DocumentService::class);
        $employee = $this->previewEmployeeId ? Employee::find($this->previewEmployeeId) : null;
        $isHtml = $this->wording !== null || $template->is_html;
        $bytes = $service->docx($template->title, $service->fill($this->source($template), $this->values, $isHtml), $isHtml, $employee);
        $name = Str::slug($template->title.' '.($employee?->employee_code ?? 'preview')).'.docx';

        return response()->streamDownload(fn () => print ($bytes), $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    private function matches()
    {
        $term = mb_strtolower(trim($this->employeeSearch));
        if ($term === '') {
            return collect();
        }

        return Employee::with(['position', 'department'])
            ->whereNotIn('id', $this->employeeIds)
            ->where(fn ($q) => $q->whereRaw('lower(display_name) like ?', ["%{$term}%"])
                ->orWhereRaw('lower(employee_code) like ?', ["%{$term}%"])
                ->orWhereRaw('lower(work_email) like ?', ["%{$term}%"]))
            ->orderBy('display_name')->limit(8)->get();
    }

    public function render()
    {
        $template = $this->template();
        $service = app(DocumentService::class);
        $previewEmployee = $this->previewEmployeeId ? Employee::with('company')->find($this->previewEmployeeId) : null;
        $defaults = $previewEmployee ? $service->defaults($previewEmployee, array_keys($this->values)) : [];

        return view('livewire.document-assign', [
            'templates' => HrDocument::assignable()->orderBy('title')->get(['id', 'title', 'version', 'category']),
            'template' => $template,
            'selected' => Employee::with(['position', 'department'])->whereIn('id', $this->employeeIds)->get()
                ->sortBy(fn ($e) => array_search($e->id, $this->employeeIds))->values(),
            'matches' => $this->matches(),
            'previewEmployee' => $previewEmployee,
            'autoFilled' => collect($defaults)->filter(fn ($v) => trim((string) $v) !== '')->keys()->all(),
            'defaults' => $defaults,
            'previewHtml' => $template?->source === 'text' ? $service->previewHtml($this->source($template), $this->values, $this->wording !== null || $template->is_html) : null,
            'labels' => collect(array_keys($this->values))->mapWithKeys(fn ($k) => [$k => $service->label($k)])->all(),
        ]);
    }
}
