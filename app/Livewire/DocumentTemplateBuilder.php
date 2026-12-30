<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentCategory;
use App\Models\DocumentVariable;
use App\Models\HrDocument;
use App\Services\DocumentService;
use App\Support\RequiresPermission;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Create or edit a template: rich text with {{variables}} and a live Word-style preview, or an uploaded file. */
class DocumentTemplateBuilder extends Component
{
    use WithFileUploads;

    public ?int $templateId = null;

    public string $title = '';

    public string $category = '';

    public string $version = '1.0';

    public string $source = 'text';

    /** Cleaned HTML from the editor. */
    public string $content = '';

    /** Page footer: text for the left, centre and right, with {{variables}} and {{page}} / {{pages}}. */
    public array $footer = DocumentService::FOOTER_DEFAULT;

    public $file = null;

    public $attachment = null;

    public bool $removeAttachment = false;

    public function mount(?HrDocument $hrDocument = null): void
    {
        if ($hrDocument?->exists) {
            $this->templateId = $hrDocument->id;
            $this->title = $hrDocument->title;
            $this->category = $hrDocument->category;
            $this->version = $hrDocument->version;
            $this->source = $hrDocument->source;
            // Older templates were plain text; the editor works in HTML from now on.
            $this->content = $hrDocument->is_html ? SafeHtml::clean($hrDocument->content) : SafeHtml::fromText($hrDocument->content);
            $this->footer = DocumentService::footerOf($hrDocument->footer);
        } else {
            $this->category = DocumentCategory::activeNames()[0] ?? '';
            $this->content = '';
        }
    }

    private function template(): ?HrDocument
    {
        return $this->templateId ? HrDocument::findOrFail($this->templateId) : null;
    }

    private function categoryChoices(): array
    {
        $names = DocumentCategory::activeNames();
        if ($this->category !== '' && $this->templateId && ! in_array($this->category, $names, true)) {
            $names[] = $this->category; // keep a type that was deactivated after this template was made
        }

        return $names;
    }

    #[RequiresPermission('templates.create', 'templates.update')]
    public function saveDraft()
    {
        return $this->persist('draft');
    }

    #[RequiresPermission('templates.publish')]
    public function publish()
    {
        return $this->persist('active');
    }

    private function persist(string $status)
    {
        $existing = $this->template();
        abort_unless(auth()->user()->can($existing ? 'templates.update' : 'templates.create'), 403);
        // Saving over a published template would take it offline, so that needs the publish permission too.
        abort_if($status === 'draft' && $existing?->status === 'active' && ! auth()->user()->can('templates.publish'), 403, 'This template is published. Create a new version instead.');
        $text = trim(strip_tags(str_replace(['<br>', '&nbsp;'], ' ', $this->content)));

        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in($this->categoryChoices())],
            'version' => ['required', 'string', 'max:20'],
            'source' => ['required', Rule::in(['text', 'file'])],
            'content' => ['nullable', 'string', 'max:100000'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx', 'max:10240'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,docx', 'max:10240'],
            'footer.left' => ['nullable', 'string', 'max:200'],
            'footer.center' => ['nullable', 'string', 'max:200'],
            'footer.right' => ['nullable', 'string', 'max:200'],
        ], [], ['footer.left' => 'left footer', 'footer.center' => 'centre footer', 'footer.right' => 'right footer', 'title' => 'document title', 'category' => 'category / type', 'file' => 'document file']);

        // A draft can be half-finished; a published template needs its body.
        if ($status === 'active' && $this->source === 'text' && $text === '') {
            throw ValidationException::withMessages(['content' => 'Write the document text before publishing.']);
        }
        if ($status === 'active' && $this->source === 'file' && ! $this->file && ! $existing?->file_path) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF or DOCX file before publishing.']);
        }

        $folder = 'hr-documents/'.auth()->user()->company_id;
        $data = [
            'title' => trim($this->title), 'category' => $this->category, 'version' => trim($this->version),
            'status' => $status, 'source' => $this->source,
            'content' => $this->source === 'text' ? SafeHtml::clean($this->content) : null,
            'is_html' => $this->source === 'text',
            'footer' => DocumentService::footerOf($this->footer),
            'updated_by' => auth()->id(),
        ];
        if ($this->source === 'file') {
            if ($this->file) {
                $data['file_path'] = $this->file->store($folder, 'local');
                $data['file_name'] = $this->file->getClientOriginalName();
            }
        } else {
            $data['file_path'] = null;
            $data['file_name'] = null;
        }
        if ($this->attachment) {
            $data['attachment_path'] = $this->attachment->store($folder, 'local');
            $data['attachment_name'] = $this->attachment->getClientOriginalName();
        } elseif ($this->removeAttachment) {
            $data['attachment_path'] = null;
            $data['attachment_name'] = null;
        }

        $doc = $existing ? tap($existing)->update($data) : HrDocument::create($data);
        // New {{variables}} typed straight into the text join the library, so they can be found and reused later.
        $service = app(DocumentService::class);
        $service->register([...$service->keys((string) $doc->content), ...$service->footerKeys($doc->footer)]);
        AuditLog::record($status === 'draft' ? 'Template saved as draft' : 'Template published', 'HrDocument', $doc->title.' v'.$doc->version);

        session()->flash('status', $status === 'draft'
            ? "“{$doc->title}” saved as a draft. Publish it when it's ready to assign."
            : "“{$doc->title}” published. Employees who already received an older version keep that version.");

        return $this->redirectRoute('documents', navigate: true);
    }

    /**
     * Save a new custom variable to the company's library and return its key for the editor to insert.
     * source: input (HR types it when assigning) or profile (read from an employee field).
     */
    #[RequiresPermission('templates.create', 'templates.update')]
    public function createVariable(string $label, string $source = 'input', ?string $field = null, ?string $default = null): ?string
    {
        $label = trim(preg_replace('/\s+/', ' ', $label));
        $key = DocumentService::normalize(preg_replace('/[^A-Za-z0-9 _]/', ' ', $label));
        $fields = DocumentService::employeeFields();
        $errors = [];
        if ($key === '' || strlen($key) > 60) {
            $errors['newVariable'] = 'Give the variable a name of up to 60 letters or numbers.';
        } elseif (isset($fields[$key]) || isset(DocumentService::ALIASES[$key])) {
            return $key; // already filled in from the employee: just use it
        }
        if ($source === 'profile' && ! isset($fields[(string) $field])) {
            $errors['newVariable'] = 'Choose which employee field fills this variable.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $variable = DocumentVariable::firstOrNew(['key' => $key]);
        if (! $variable->exists) {
            $variable->fill([
                'label' => Str::limit($label, 100, ''), 'source' => $source === 'profile' ? 'profile' : 'input',
                'profile_field' => $source === 'profile' ? $field : null,
                'default_value' => trim((string) $default) !== '' ? Str::limit(trim($default), 255, '') : null,
                'created_by' => auth()->id(),
            ])->save();
            AuditLog::record('Template variable added', 'DocumentVariable', $key);
        }

        return $key;
    }

    /** Everything HR can insert, for the variable search: employee fields and the saved custom variables. */
    private function catalog(): array
    {
        $service = app(DocumentService::class);
        $usage = [];
        foreach (HrDocument::whereNotNull('content')->where('source', 'text')->get(['id', 'content']) as $doc) {
            foreach ($service->keys($doc->content) as $k) {
                $usage[$k] = ($usage[$k] ?? 0) + 1;
            }
        }
        $fields = DocumentService::employeeFields();
        $items = [];
        foreach ($fields as $key => $label) {
            $items[] = ['key' => $key, 'label' => $label, 'group' => isset(DocumentService::KNOWN[$key]) || isset(DocumentService::RECORD_FIELDS[$key]) ? 'Employee record' : 'Employee profile', 'from' => 'Filled in automatically', 'uses' => $usage[$key] ?? 0];
        }
        foreach ($service->library() as $key => $v) {
            if (isset($fields[$key])) {
                continue;
            }
            $items[] = ['key' => $key, 'label' => $v->label, 'group' => 'Saved custom variables',
                'from' => $v->source === 'profile' ? 'From '.($fields[$v->profile_field] ?? 'employee') : 'HR enters it when assigning'.($v->default_value ? ' · default “'.$v->default_value.'”' : ''),
                'uses' => $usage[$key] ?? 0];
        }

        return $items;
    }

    #[RequiresPermission('templates.create', 'templates.update')]
    public function resetFooter(): void
    {
        $this->footer = DocumentService::FOOTER_DEFAULT;
    }

    public function downloadDocx()
    {
        $service = app(DocumentService::class);
        $bytes = $service->docx(trim($this->title) ?: 'Untitled template', SafeHtml::clean($this->content), true, null, null, $this->footer, trim($this->version));

        return response()->streamDownload(fn () => print ($bytes), Str::slug($this->title ?: 'template').'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public function downloadAttachment()
    {
        $doc = $this->template();
        abort_unless($doc?->attachment_path && Storage::disk('local')->exists($doc->attachment_path), 404);

        return Storage::disk('local')->download($doc->attachment_path, $doc->attachment_name);
    }

    public function render()
    {
        $service = app(DocumentService::class);
        $catalog = $this->catalog();
        $suggested = DocumentService::defaultsForCategory($this->category);
        $labels = collect($catalog)->pluck('label', 'key')->all() + collect($suggested)->mapWithKeys(fn ($k) => [$k => $service->label($k)])->all();

        return view('livewire.document-template-builder', [
            'categories' => $this->categoryChoices(),
            'template' => $this->template(),
            'variables' => $suggested,
            'labels' => $labels,
            'catalog' => $catalog,
            'autoKeys' => array_keys(DocumentService::employeeFields() + DocumentService::ALIASES),
            'aliases' => DocumentService::ALIASES,
            'fieldChoices' => DocumentService::employeeFields(),
            // Quick additions for the page footer (token => chip text).
            'footerTokens' => ['Page {{page}} of {{pages}}' => 'Page X of Y', '{{company_name}}' => 'Company name', '{{document_title}}' => 'Document title',
                'v{{document_version}}' => 'Version', '{{employee_name}}' => 'Employee name', '{{current_date}}' => "Today's date", 'Confidential' => 'Confidential'],
        ]);
    }
}
