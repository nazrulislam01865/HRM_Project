<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\EmployeeDocumentType;
use App\Models\EmployeeProfile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Master Data → Document → Document setup: the documents employees can be asked to upload on
 * their profile (résumé, proof of address, academic certificates, tax ID, …). Who must upload
 * which is set on Document requirements.
 */
class DocumentSetup extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $instructions = '';

    public bool $allowsMultiple = false;

    public bool $active = true;

    public function mount(): void
    {
        EmployeeDocumentType::ensureDefaults(auth()->user()->company_id);
    }

    public function openModal(?int $id = null): void
    {
        $this->resetErrorBag();
        $this->reset('name', 'instructions', 'editingId', 'allowsMultiple');
        $this->active = true;

        if ($id) {
            $type = EmployeeDocumentType::findOrFail($id);
            $this->editingId = $type->id;
            $this->name = $type->name;
            $this->instructions = (string) $type->instructions;
            $this->allowsMultiple = $type->allows_multiple;
            $this->active = $type->is_active;
        }

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->resetErrorBag();
        $this->showModal = false;
    }

    #[\App\Support\RequiresPermission('document_setup.create', 'document_setup.update')]
    public function save(): void
    {
        $companyId = auth()->user()->company_id;
        $editing = $this->editingId ? EmployeeDocumentType::findOrFail($this->editingId) : null;
        abort_unless(auth()->user()->can($editing ? 'document_setup.update' : 'document_setup.create'), 403);

        $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('employee_document_types', 'name')->where('company_id', $companyId)->ignore($editing?->id)],
            'instructions' => ['nullable', 'string', 'max:500'],
        ], [], ['name' => 'document name']);

        $values = ['name' => trim($this->name), 'instructions' => trim($this->instructions) ?: null, 'allows_multiple' => $this->allowsMultiple, 'is_active' => $this->active];

        if ($editing) {
            $editing->update($values);
            AuditLog::record('Employee document type updated', 'EmployeeDocumentType', $editing->name);
        } else {
            // A stable storage key for the files; never shown and never changed after creation.
            $base = 'doc_'.Str::slug($values['name'], '_');
            $key = $base;
            for ($n = 2; EmployeeDocumentType::where('key', $key)->exists() || isset(EmployeeProfile::ATTACHMENT_SLOTS[$key]); $n++) {
                $key = $base.'_'.$n;
            }
            EmployeeDocumentType::create($values + ['key' => Str::limit($key, 50, ''), 'sort' => (int) EmployeeDocumentType::max('sort') + 1]);
            AuditLog::record('Employee document type added', 'EmployeeDocumentType', $values['name']);
        }

        $this->showModal = false;
        session()->flash('status', $editing ? 'Document updated.' : 'Document added. Set who must upload it on Document requirements.');
    }

    #[\App\Support\RequiresPermission('document_setup.delete')]
    public function delete(int $id): void
    {
        $type = EmployeeDocumentType::findOrFail($id);
        if ($type->is_system) {
            session()->flash('error', "{$type->name} is built in. Deactivate it, or set it to “Not needed” on Document requirements.");

            return;
        }
        $uploads = EmployeeProfile::whereNotNull('attachments')->get()->filter(fn ($p) => ! empty($p->attachments[$type->key] ?? []))->count();
        if ($uploads) {
            session()->flash('error', "{$uploads} employee(s) have uploaded {$type->name}. Deactivate it instead so their files are kept.");

            return;
        }

        AuditLog::record('Employee document type deleted', 'EmployeeDocumentType', $type->name);
        $type->delete();
        session()->flash('status', 'Document deleted.');
    }

    #[\App\Support\RequiresPermission('document_setup.update')]
    public function move(int $id, int $step): void
    {
        $types = EmployeeDocumentType::orderBy('sort')->orderBy('name')->get()->values();
        $at = $types->search(fn ($t) => $t->id === $id);
        $to = $at === false ? false : $at + $step;
        if ($at === false || $to < 0 || $to >= $types->count()) {
            return;
        }
        $ordered = $types->all();
        [$ordered[$at], $ordered[$to]] = [$ordered[$to], $ordered[$at]];
        foreach ($ordered as $i => $type) {
            $type->update(['sort' => $i]);
        }
    }

    public function render()
    {
        $types = EmployeeDocumentType::withCount([
            'requirements as mandatory_count' => fn ($q) => $q->where('requirement', 'mandatory'),
            'requirements as optional_count' => fn ($q) => $q->where('requirement', 'optional'),
        ])->orderBy('sort')->orderBy('name')->get();

        return view('livewire.document-setup', ['types' => $types]);
    }
}
