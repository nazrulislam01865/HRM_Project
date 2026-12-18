<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentCategory;
use App\Models\Employee;
use App\Models\HrDocument;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    /** Assign Documents modal: one employee, a due date and any number of published templates. */
    public bool $assigning = false;

    public ?int $assignEmployeeId = null;

    public string $assignDue = '';

    /** @var array<int, int|string> */
    public array $assignIds = [];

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

    #[\App\Support\RequiresPermission('templates.update')]
    public function toggleArchive(int $id): void
    {
        $doc = HrDocument::findOrFail($id);
        $doc->update(['archived_at' => $doc->archived_at ? null : now()]);
        AuditLog::record($doc->archived_at ? 'Template archived' : 'Template restored', 'HrDocument', $doc->title);
    }

    #[\App\Support\RequiresPermission('assign.create')]
    public function openAssign(?int $templateId = null): void
    {
        $this->resetErrorBag();
        $this->assigning = true;
        $this->assignEmployeeId = null;
        $this->assignDue = now()->addDays(7)->toDateString();
        $this->assignIds = $templateId ? [(string) $templateId] : [];
        $this->viewingId = null;
    }

    public function closeAssign(): void
    {
        $this->assigning = false;
        $this->resetErrorBag();
    }

    #[\App\Support\RequiresPermission('assign.create')]
    public function assignDocuments()
    {
        $companyId = auth()->user()->company_id;
        $this->validate([
            'assignEmployeeId' => ['required', Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'assignDue' => ['required', 'date', 'after_or_equal:today'],
            'assignIds' => ['required', 'array', 'min:1'],
            'assignIds.*' => [Rule::exists('hr_documents', 'id')->where('company_id', $companyId)->whereNull('archived_at')->where('status', 'active')],
        ], [
            'assignEmployeeId.required' => 'Choose an employee.',
            'assignIds.required' => 'Select at least one template.',
            'assignIds.min' => 'Select at least one template.',
            'assignIds.*.exists' => 'One of the selected templates is no longer published.',
            'assignDue.after_or_equal' => 'The due date cannot be in the past.',
        ], ['assignDue' => 'due date']);

        $service = app(DocumentService::class);
        $employee = Employee::with('user')->findOrFail($this->assignEmployeeId);
        $templates = HrDocument::whereIn('id', $this->assignIds)->orderBy('title')->get();

        // Templates whose values all come from the employee record go out now. The others need values HR
        // types in (custom variables): they become drafts and open on the Assign page to fill in and send.
        $review = [];
        $ready = $templates->reject(function ($t) use ($service, $employee, &$review) {
            if ($t->source !== 'text') {
                return false;
            }
            $blank = array_filter($service->defaults($employee, $service->keys($t->content)), fn ($v) => trim($v) === '');
            if ($blank) {
                [$draft] = $service->assign($t, $employee, null, null, ['status' => 'draft', 'due_at' => $this->assignDue, 'remind_before_due' => true]);
                if ($draft) {
                    $review[] = $draft->id;
                }
            }

            return (bool) $blank;
        });

        $created = $skipped = $mailed = 0;
        foreach ($ready as $t) {
            [$assignment, $sent] = $service->assign($t, $employee, null, null, ['due_at' => $this->assignDue, 'remind_before_due' => true]);
            $assignment ? $created++ : $skipped++;
            $mailed += $sent ? 1 : 0;
        }

        $note = ($created ? "Assigned {$created} ".Str::plural('document', $created)." to {$employee->display_name}".($mailed ? ', email sent' : '').'.' : '')
            .($skipped ? " {$skipped} ".Str::plural('was', $skipped).' already assigned and skipped.' : '');
        if ($review) {
            session()->flash('status', trim($note.' '.(count($review) === 1 ? 'One document needs' : count($review).' documents need').' values only you can enter. Fill them in and send.'));

            return $this->redirectRoute('documents.assign', ['draft' => $review[0], 'queue' => implode(',', array_slice($review, 1)) ?: null, 'step' => 1, 'of' => count($review)], navigate: true);
        }
        session()->flash('status', trim($note));

        return $this->redirectRoute('documents.tracking', navigate: true);
    }

    /** Copy a template as a draft with the next version number, then open it for editing. */
    #[\App\Support\RequiresPermission('templates.create')]
    public function createVersion(int $id)
    {
        $doc = HrDocument::findOrFail($id);
        $copy = $doc->replicate(['archived_at']);
        $copy->version = self::nextVersion($doc->version);
        $copy->status = 'draft';
        $copy->updated_by = auth()->id();
        $copy->save();
        AuditLog::record('Template version created', 'HrDocument', $copy->title.' v'.$copy->version);
        session()->flash('status', "Draft v{$copy->version} of “{$copy->title}” created. Publish it when it's ready; v{$doc->version} stays as it is until you archive it.");

        return $this->redirectRoute('documents.edit', $copy, navigate: true);
    }

    public static function nextVersion(string $version): string
    {
        if (preg_match('/^(.*?)(\d+)$/', trim($version), $m)) {
            return $m[1].((int) $m[2] + 1);
        }

        return trim($version).'.1';
    }

    #[\App\Support\RequiresPermission('templates.create')]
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
            $bytes = $service->docx($doc->title, (string) $doc->content, $doc->is_html, null, null, $doc->footer, $doc->version);

            return response()->streamDownload(fn () => print ($bytes), Str::slug($doc->title).'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
        }
        $employee = new Employee(['display_name' => 'Employee name', 'employee_code' => '—']);
        $bytes = $service->pdf($doc->title, $doc->version, (string) $doc->content, $employee, null, $doc->is_html,
            $service->fillFooter($doc->footer, $service->defaults($employee, $service->footerKeys($doc->footer)), $doc->title, $doc->version));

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
            'assignEmployees' => $this->assigning ? Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']) : collect(),
            'assignTemplates' => $this->assigning ? HrDocument::whereNull('archived_at')->where('status', 'active')->orderBy('title')->get(['id', 'title', 'version', 'category']) : collect(),
        ]);
    }
}
