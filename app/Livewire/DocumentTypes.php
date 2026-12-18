<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentCategory;
use App\Models\HrDocument;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Master data for the category / type shown on every HR document template. */
class DocumentTypes extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public bool $active = true;

    public string $stage = 'onboarding';

    public function openModal(?int $id = null): void
    {
        $this->resetErrorBag();
        $this->reset('name', 'editingId');
        $this->active = true;
        $this->stage = 'onboarding';

        if ($id) {
            $category = DocumentCategory::findOrFail($id);
            $this->editingId = $category->id;
            $this->name = $category->name;
            $this->active = $category->is_active;
            $this->stage = $category->stage;
        }

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->resetErrorBag();
        $this->showModal = false;
    }

    #[\App\Support\RequiresPermission('document_types.create', 'document_types.update')]
    public function save(): void
    {
        $companyId = auth()->user()->company_id;
        $editing = $this->editingId ? DocumentCategory::findOrFail($this->editingId) : null;
        abort_unless(auth()->user()->can($editing ? 'document_types.update' : 'document_types.create'), 403);

        $this->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('document_categories', 'name')->where('company_id', $companyId)->ignore($editing?->id),
            ],
            'stage' => ['required', Rule::in(array_keys(DocumentCategory::STAGES))],
        ], [], ['name' => 'category / type']);

        $name = trim($this->name);

        if ($editing) {
            // Keep templates that already use the old name pointing at the renamed type.
            if ($editing->name !== $name) {
                HrDocument::where('category', $editing->name)->update(['category' => $name]);
            }
            $editing->update(['name' => $name, 'stage' => $this->stage, 'is_active' => $this->active]);
            AuditLog::record('Document type updated', 'DocumentCategory', $name);
        } else {
            DocumentCategory::create(['name' => $name, 'stage' => $this->stage, 'is_active' => $this->active]);
            AuditLog::record('Document type added', 'DocumentCategory', $name);
        }

        $this->showModal = false;
        session()->flash('status', 'Document type saved.');
    }

    #[\App\Support\RequiresPermission('document_types.delete')]
    public function delete(int $id): void
    {
        $category = DocumentCategory::findOrFail($id);
        $used = HrDocument::where('category', $category->name)->count();

        if ($used) {
            session()->flash('error', "{$category->name} is used by {$used} template(s). Deactivate it instead.");

            return;
        }

        AuditLog::record('Document type deleted', 'DocumentCategory', $category->name);
        $category->delete();
        session()->flash('status', 'Document type deleted.');
    }

    public function render()
    {
        $categories = DocumentCategory::orderBy('name')->get();
        $counts = HrDocument::selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');

        return view('livewire.document-types', ['categories' => $categories, 'counts' => $counts]);
    }
}
