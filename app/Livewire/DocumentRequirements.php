<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\DocumentRequirement;
use App\Models\Employee;
use App\Models\EmployeeDocumentType;
use App\Models\Position;
use App\Models\Role;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Master Data → Document → Document requirements.
 *
 * For "All employees", an access role (HR Admin, Manager, Employee, …) or a job position
 * (Software Engineer, Driver, …), HR marks each document mandatory, optional or not needed.
 * Roles and positions can also "use the default", i.e. follow the All employees rule.
 * When both a position and a role rule apply to someone, the position rule wins (it is the more specific).
 */
class DocumentRequirements extends Component
{
    /** all | role:<id> | position:<id> */
    #[Url(as: 'for', except: 'all')]
    public string $scope = 'all';

    /** type id => mandatory | optional | not_needed | inherit */
    public array $levels = [];

    public string $positionSearch = '';

    public function mount(): void
    {
        EmployeeDocumentType::ensureDefaults(auth()->user()->company_id);
        if (! $this->parseScope($this->scope)) {
            $this->scope = 'all';
        }
        $this->loadLevels();
    }

    public function selectScope(string $scope): void
    {
        if ($this->parseScope($scope)) {
            $this->scope = $scope;
            $this->resetErrorBag();
            $this->loadLevels();
        }
    }

    /** @return array{0: string, 1: ?int}|null */
    private function parseScope(string $scope): ?array
    {
        if ($scope === 'all') {
            return ['all', null];
        }
        if (preg_match('/^(role|position):(\d+)$/', $scope, $m)) {
            $exists = $m[1] === 'role' ? Role::whereKey($m[2])->exists() : Position::whereKey($m[2])->exists();

            return $exists ? [$m[1], (int) $m[2]] : null;
        }

        return null;
    }

    private function loadLevels(): void
    {
        [$type, $id] = $this->parseScope($this->scope);
        $rules = DocumentRequirement::where('scope_type', $type)->where('scope_id', $id)->pluck('requirement', 'employee_document_type_id');
        $this->levels = [];
        foreach (EmployeeDocumentType::orderBy('sort')->get() as $doc) {
            $this->levels[$doc->id] = $rules[$doc->id] ?? ($type === 'all' ? $doc->defaultLevel() : 'inherit');
        }
    }

    #[\App\Support\RequiresPermission('document_requirements.update')]
    public function setAll(string $level): void
    {
        foreach ($this->levels as $id => $_) {
            $this->levels[$id] = $level;
        }
    }

    #[\App\Support\RequiresPermission('document_requirements.update')]
    public function save(): void
    {
        [$type, $id] = $this->parseScope($this->scope) ?? abort(404);
        $allowed = $type === 'all' ? array_keys(DocumentRequirement::LEVELS) : [...array_keys(DocumentRequirement::LEVELS), 'inherit'];
        $docs = EmployeeDocumentType::pluck('id')->all();

        foreach ($this->levels as $docId => $level) {
            if (! in_array((int) $docId, $docs, true) || ! in_array($level, $allowed, true)) {
                continue;
            }
            $where = ['employee_document_type_id' => (int) $docId, 'scope_type' => $type, 'scope_id' => $id];
            if ($level === 'inherit') {
                DocumentRequirement::where($where)->delete();
            } else {
                DocumentRequirement::updateOrCreate($where, ['requirement' => $level]);
            }
        }

        $label = $this->scopeLabel($type, $id);
        AuditLog::record('Document requirements updated', 'DocumentRequirement', $label);
        $this->dispatch('toast', type: 'success', title: 'Requirements saved', message: "Applied to {$label}. Employees see the change on their Documents tab right away.");
        $this->loadLevels();
    }

    private function scopeLabel(string $type, ?int $id): string
    {
        return match ($type) {
            'role' => 'the '.Role::find($id)?->name.' role',
            'position' => Position::find($id)?->name.' position',
            default => 'all employees',
        };
    }

    public function render()
    {
        [$type, $id] = $this->parseScope($this->scope) ?? ['all', null];
        $docs = EmployeeDocumentType::orderBy('sort')->orderBy('name')->get();
        $defaults = DocumentRequirement::where('scope_type', 'all')->pluck('requirement', 'employee_document_type_id');
        // What "use the default" means for each document right now.
        $inherited = $docs->mapWithKeys(fn ($d) => [$d->id => $defaults[$d->id] ?? $d->defaultLevel()]);

        $overrides = DocumentRequirement::where('scope_type', '!=', 'all')
            ->selectRaw('scope_type, scope_id, count(*) as total')->groupBy('scope_type', 'scope_id')->get()
            ->mapWithKeys(fn ($r) => [$r->scope_type.':'.$r->scope_id => $r->total]);

        $roles = Role::orderBy('name')->get();
        $positions = Position::with('department')
            ->when(trim($this->positionSearch) !== '', fn ($q) => $q->where('name', 'ilike', '%'.trim($this->positionSearch).'%'))
            ->orderBy('name')->get()->groupBy(fn ($p) => $p->department?->name ?? 'No department')->sortKeys();

        $affected = match ($type) {
            'role' => Employee::whereHas('user', fn ($q) => $q->where('role_id', $id))->count(),
            'position' => Employee::where('position_id', $id)->count(),
            default => Employee::count(),
        };

        return view('livewire.document-requirements', [
            'docs' => $docs, 'inherited' => $inherited, 'overrides' => $overrides, 'roles' => $roles, 'positions' => $positions,
            'scopeType' => $type, 'scopeName' => $type === 'all' ? 'All employees' : ($type === 'role' ? Role::find($id)?->name : Position::find($id)?->name),
            'affected' => $affected,
        ]);
    }
}
