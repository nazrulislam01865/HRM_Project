<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentCategory;
use App\Models\Employee;
use App\Models\HrDocument;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** HR Document Library: every template with its category, version, usage and status. */
class DocumentLibrary extends Component
{
    use WithPagination;

    #[Url(as: 'tab', except: 'all')]
    public string $tab = 'all';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    public bool $showArchived = false;

    public ?int $viewingId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'category', 'source', 'sort', 'showArchived'], true)) {
            $this->resetPage();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->resetPage();
    }

    public function view(int $id): void
    {
        $this->viewingId = HrDocument::findOrFail($id)->id;
    }

    public function closeView(): void
    {
        $this->viewingId = null;
    }

    public function toggleArchive(int $id): void
    {
        $doc = HrDocument::findOrFail($id);
        $doc->update(['archived_at' => $doc->archived_at ? null : now()]);
        AuditLog::record($doc->archived_at ? 'Template archived' : 'Template restored', 'HrDocument', $doc->title);
    }

    public function duplicate(int $id)
    {
        $doc = HrDocument::findOrFail($id);
        $copy = $doc->replicate(['archived_at']);
        $copy->title = $doc->title.' (copy)';
        $copy->status = 'draft';
        $copy->updated_by = auth()->id();
        $copy->save();

        return $this->redirectRoute('documents.edit', $copy, navigate: true);
    }

    public function download(int $id, string $format = 'pdf')
    {
        $doc = HrDocument::findOrFail($id);
        if ($doc->source === 'file') {
            return Storage::disk('local')->download($doc->file_path, $doc->file_name);
        }
        $service = app(DocumentService::class);
        if ($format === 'docx') {
            $bytes = $service->docx($doc->title, (string) $doc->content, $doc->is_html);

            return response()->streamDownload(fn () => print ($bytes), Str::slug($doc->title).'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
        }
        $employee = new Employee(['display_name' => 'Employee name', 'employee_code' => '—']);
        $bytes = $service->pdf($doc->title, $doc->version, (string) $doc->content, $employee, null, $doc->is_html);

        return response()->streamDownload(fn () => print ($bytes), Str::slug($doc->title).'-template.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function render()
    {
        $all = HrDocument::query()->when(! $this->showArchived, fn ($q) => $q->whereNull('archived_at'));
        $categoryCounts = (clone $all)->selectRaw('category, count(*) as total')->groupBy('category')->orderByDesc('total')->pluck('total', 'category');

        $query = HrDocument::with('updater')->withCount(['assignments' => fn ($q) => $q->where('status', 'sent')])
            ->when(! $this->showArchived, fn ($q) => $q->whereNull('archived_at'))
            ->when($this->tab !== 'all', fn ($q) => $q->where('category', $this->tab))
            ->when($this->category !== '', fn ($q) => $q->where('category', $this->category))
            ->when($this->source !== '', fn ($q) => $q->where('source', $this->source))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.mb_strtolower(trim($this->search)).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(title) like ?', [$term])->orWhereRaw('lower(category) like ?', [$term]));
            });

        match ($this->sort) {
            'oldest' => $query->orderBy('updated_at'),
            'name' => $query->orderBy('title'),
            'most_used' => $query->orderByDesc('assignments_count')->orderBy('title'),
            default => $query->orderByDesc('updated_at'),
        };

        $live = HrDocument::whereNull('archived_at');
        $employeeTotal = Employee::count();

        return view('livewire.document-library', [
            'documents' => $query->paginate(10),
            'stats' => [
                'total' => (clone $live)->count(),
                'used' => (clone $live)->whereHas('assignments', fn ($q) => $q->where('status', 'sent'))->count(),
                'policies' => (clone $live)->where('status', 'active')->whereRaw('lower(category) like ?', ['%polic%'])->count(),
                'drafts' => (clone $live)->where('status', 'draft')->count(),
            ],
            'tabs' => $categoryCounts->take(5),
            'tabTotal' => $categoryCounts->sum(),
            'categories' => DocumentCategory::activeNames(),
            'employeeTotal' => $employeeTotal,
            'viewing' => $this->viewingId ? HrDocument::find($this->viewingId) : null,
        ]);
    }
}
