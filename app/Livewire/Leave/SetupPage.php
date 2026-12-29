<?php

namespace App\Livewire\Leave;

use App\Models\AuditLog;
use App\Support\RequiresPermission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;

/** A list with an add / edit window, used by every leave setup page. A page declares its fields and columns. */
abstract class SetupPage extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function title(): string;

    abstract protected function subtitle(): string;

    /** @return array<string, array{label: string, type: string, rules: array, default?: mixed, options?: array, hint?: string}> */
    abstract protected function fields(): array;

    /** @return array<string, \Closure> column heading => value of a row */
    abstract protected function columns(): array;

    protected function rows()
    {
        return $this->model()::query()->orderBy('id')->get();
    }

    /** A page may add its own block above the list: [view name, data]. */
    protected function extra(): ?array
    {
        return null;
    }

    /** Extra checks after validation. @return array<string, string> field => message */
    protected function check(array $data): array
    {
        return [];
    }

    public function open(?int $id = null): void
    {
        $this->resetErrorBag();
        $row = $id ? $this->model()::findOrFail($id) : null;
        $this->editingId = $row?->id;
        $this->form = [];
        foreach ($this->fields() as $name => $field) {
            $value = $row ? $row->{$name} : ($field['default'] ?? ($field['type'] === 'checks' ? [] : ($field['type'] === 'check' ? false : '')));
            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d');
            }
            $this->form[$name] = $field['type'] === 'checks' ? array_map('strval', (array) $value) : $value;
        }
        $this->showModal = true;
    }

    public function close(): void
    {
        $this->showModal = false;
    }

    #[RequiresPermission('leave_setup.create', 'leave_setup.update')]
    public function save(): void
    {
        $row = $this->editingId ? $this->model()::findOrFail($this->editingId) : null;
        abort_unless(auth()->user()->can($row ? 'leave_setup.update' : 'leave_setup.create'), 403);
        $fields = $this->fields();
        $this->validate(
            collect($fields)->mapWithKeys(fn ($f, $n) => ["form.$n" => $f['rules']])->all(),
            [],
            collect($fields)->mapWithKeys(fn ($f, $n) => ["form.$n" => strtolower($f['label'])])->all(),
        );
        $data = collect($fields)->map(function ($f, $n) {
            $v = $this->form[$n] ?? null;

            return match (true) {
                $f['type'] === 'check' => (bool) $v,
                $f['type'] === 'checks' => array_map('intval', (array) $v),
                $v === '' => null,
                default => $v,
            };
        })->all();
        foreach ($this->check($data) as $field => $message) {
            $this->addError("form.$field", $message);
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        DB::transaction(function () use (&$row, $data) {
            $row ? $row->update($data) : $row = $this->model()::create($data);
            $this->saved($row);
        });
        AuditLog::record($this->editingId ? 'Leave setup updated' : 'Leave setup added', $this->title(), '#'.$row->id);
        $this->showModal = false;
        session()->flash('status', 'Saved.');
    }

    protected function saved(Model $row): void {}

    #[RequiresPermission('leave_setup.delete')]
    public function delete(int $id): void
    {
        $row = $this->model()::findOrFail($id);
        try {
            DB::transaction(fn () => $row->delete());
        } catch (QueryException) {
            session()->flash('error', 'This is in use and cannot be deleted. Switch it off instead.');

            return;
        }
        AuditLog::record('Leave setup deleted', $this->title(), '#'.$id);
        session()->flash('status', 'Deleted.');
    }

    public function render()
    {
        return view('livewire.leave.setup', [
            'title' => $this->title(), 'subtitle' => $this->subtitle(), 'fields' => $this->fields(),
            'columns' => $this->columns(), 'rows' => $this->rows(), 'extra' => $this->extra(),
        ]);
    }

    /** A "unique in this company" rule that ignores the row being edited. */
    protected function unique(string $table, string $column): Unique
    {
        return Rule::unique($table, $column)->where('company_id', auth()->user()->company_id)->ignore($this->editingId);
    }

    protected function inCompany(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('company_id', auth()->user()->company_id);
    }
}
