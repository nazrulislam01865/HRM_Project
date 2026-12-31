<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Department master with the Department Head (HOD), the backup / acting HOD and whether approvals may route to them. */
class DepartmentSetup extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public bool $panel = false;

    /** Ticked departments (for switching several on or off together). */
    public array $selected = [];

    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public string $location = '';

    public ?int $headId = null;

    public ?int $backupId = null;

    public bool $syncApprovals = true;

    public bool $isActive = true;

    #[RequiresPermission('org_structure.create', 'department_heads.update')]
    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $this->editingId = $id;
        $d = $id ? Department::findOrFail($id) : null;
        abort_unless($id ? auth()->user()->can('department_heads.update') : auth()->user()->can('org_structure.create'), 403);
        $this->name = $d?->name ?? '';
        $this->code = $d?->code ?? Department::suggestCode();
        $this->location = (string) $d?->location;
        $this->headId = $d?->head_id;
        $this->backupId = $d?->backup_head_id;
        $this->syncApprovals = $d?->sync_approvals ?? true;
        $this->isActive = $d?->is_active ?? true;
        $this->panel = true;
    }

    public function close(): void
    {
        $this->panel = false;
    }

    #[RequiresPermission('org_structure.create', 'department_heads.update')]
    public function save(): void
    {
        $companyId = auth()->user()->company_id;
        $d = $this->editingId ? Department::findOrFail($this->editingId) : null;
        abort_unless($d ? auth()->user()->can('department_heads.update') : auth()->user()->can('org_structure.create'), 403);
        $person = Rule::exists('employees', 'id')->where('company_id', $companyId);
        $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->where('company_id', $companyId)->ignore($d?->id)],
            'code' => ['required', 'string', 'max:20', Rule::unique('departments', 'code')->where('company_id', $companyId)->ignore($d?->id)],
            'location' => ['nullable', 'string', 'max:120'],
            'headId' => ['nullable', $person],
            'backupId' => ['nullable', $person, 'different:headId'],
        ], ['backupId.different' => 'The backup must be a different person from the Department Head.'], ['headId' => 'Department Head', 'backupId' => 'backup HOD']);

        $data = ['name' => trim($this->name), 'code' => strtoupper(trim($this->code)), 'location' => trim($this->location) ?: null,
            'head_id' => $this->headId, 'backup_head_id' => $this->backupId, 'sync_approvals' => $this->syncApprovals, 'is_active' => $this->isActive];
        // Changing the department itself belongs to "Departments & positions".
        if ($d && ! auth()->user()->can('org_structure.update')) {
            $data = array_diff_key($data, array_flip(['name', 'code', 'location', 'is_active']));
        }
        $before = $d ? $d->only(['head_id', 'backup_head_id', 'sync_approvals', 'is_active']) : [];
        $d ? $d->update($data) : $d = Department::create($data);
        $names = fn ($id) => $id ? Employee::withoutGlobalScopes()->find($id)?->display_name : null;
        AuditLog::record($this->editingId ? 'Department updated' : 'Department created', 'Department', $d->name, array_filter([
            'head' => ['from' => $names($before['head_id'] ?? null), 'to' => $names($d->head_id)],
            'backup head' => ['from' => $names($before['backup_head_id'] ?? null), 'to' => $names($d->backup_head_id)],
            'approval sync' => $this->syncApprovals ? 'on' : 'off',
        ], fn ($v) => is_string($v) || ($v['from'] ?? null) !== ($v['to'] ?? null)));
        session()->flash('status', $d->name.' saved.');
        $this->panel = false;
    }

    #[RequiresPermission('org_structure.update')]
    public function setStatus(array $ids, bool $active): void
    {
        $departments = Department::whereIn('id', $ids)->get();
        foreach ($departments as $d) {
            $d->update(['is_active' => $active]);
            AuditLog::record($active ? 'Department activated' : 'Department deactivated', 'Department', $d->name);
        }
        $this->selected = [];
        session()->flash('status', $departments->count().' '.str('department')->plural($departments->count()).($active ? ' switched on.' : ' switched off.'));
    }

    public function selectAll(): void
    {
        $ids = $this->query()->pluck('id')->map(fn ($i) => (string) $i)->all();
        $this->selected = array_diff($ids, $this->selected) === [] ? [] : $ids;
    }

    #[RequiresPermission('org_structure.export')]
    public function export()
    {
        $rows = $this->query()->with(['head', 'backupHead'])->withCount('employees')->get();
        AuditLog::record('Department list exported', 'Department', $rows->count().' rows');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Department', 'Location', 'Employees', 'HOD', 'Backup HOD', 'Status']);
            foreach ($rows as $d) {
                fputcsv($out, [$d->code, $d->name, $d->location, $d->employees_count, $d->head?->display_name, $d->backupHead?->display_name, $d->is_active ? 'Active' : 'Inactive']);
            }
            fclose($out);
        }, 'departments-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function query()
    {
        return Department::query()->orderBy('name')
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$this->search}%")->orWhere('code', 'ilike', "%{$this->search}%")));
    }

    public function render()
    {
        return view('livewire.department-setup', [
            'departments' => $this->query()->with(['head.position', 'backupHead.position'])->withCount('employees')->get(),
            'people' => Employee::with('position')->orderBy('display_name')->get(),
            'locations' => Department::whereNotNull('location')->distinct()->orderBy('location')->pluck('location'),
        ]);
    }
}
