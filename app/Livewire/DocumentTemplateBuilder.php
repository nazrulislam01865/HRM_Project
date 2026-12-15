<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentCategory;
use App\Models\HrDocument;
use App\Services\DocumentService;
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

    public function saveDraft()
    {
        return $this->persist('draft');
    }

    public function publish()
    {
        return $this->persist('active');
    }

    private function persist(string $status)
    {
        $existing = $this->template();
        $text = trim(strip_tags(str_replace(['<br>', '&nbsp;'], ' ', $this->content)));

        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in($this->categoryChoices())],
            'version' => ['required', 'string', 'max:20'],
            'source' => ['required', Rule::in(['text', 'file'])],
            'content' => ['nullable', 'string', 'max:100000'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx', 'max:10240'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,docx', 'max:10240'],
        ], [], ['title' => 'document title', 'category' => 'category / type', 'file' => 'document file']);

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
        AuditLog::record($status === 'draft' ? 'Template saved as draft' : 'Template published', 'HrDocument', $doc->title.' v'.$doc->version);

        session()->flash('status', $status === 'draft'
            ? "“{$doc->title}” saved as a draft. Publish it when it's ready to assign."
            : "“{$doc->title}” published. Employees who already received an older version keep that version.");

        return $this->redirectRoute('documents', navigate: true);
    }

    public function downloadDocx()
    {
        $service = app(DocumentService::class);
        $bytes = $service->docx(trim($this->title) ?: 'Untitled template', SafeHtml::clean($this->content), true);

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
        $labels = collect(DocumentService::SUGGESTED)->mapWithKeys(fn ($k) => [$k => app(DocumentService::class)->label($k)]);

        return view('livewire.document-template-builder', [
            'categories' => $this->categoryChoices(),
            'template' => $this->template(),
            'variables' => DocumentService::SUGGESTED,
            'labels' => $labels->merge(collect(DocumentService::KNOWN))->all(),
        ]);
    }
}
