<?php

namespace App\Livewire\Leave;

use App\Models\AuditLog;
use App\Services\ApprovalRouting;
use App\Services\ProcessRequests;
use App\Support\Access;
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
    /** The access branch whose create, update, delete and publish keys guard this page. */
    protected string $branch;

    /** The process that approves a live record, and the kind of record it changes (ProcessRequests::RECORDS). */
    protected ?string $process = null;

    protected string $record = '';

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

    /** A page that shows its records in its own way names that view here. */
    protected function template(): string
    {
        return 'livewire.leave.setup';
    }

    /** Is this record live, so that saving it needs the publish permission? */
    protected function isLive(Model|array $row): bool
    {
        return false;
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

    public function save(): void
    {
        $row = $this->editingId ? $this->model()::findOrFail($this->editingId) : null;
        abort_unless(auth()->user()->can($this->branch.($row ? '.update' : '.create')), 403);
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
        // Making a record live, or changing one that already is, needs "Publish".
        if (in_array($this->branch.'.publish', Access::keys(), true) && ! auth()->user()->can($this->branch.'.publish') && ($this->isLive($data) || ($row && $this->isLive($row)))) {
            $this->addError('form.'.array_key_first($fields), 'This is in use, or would be at once. Someone who may publish has to save it.');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        if ($this->process && ($this->isLive($data) || ($row && $this->isLive($row)))) {
            app(ApprovalRouting::class)->ensureOpen(auth()->user()->company_id, $this->process);
            if (app(ApprovalRouting::class)->required(auth()->user()->company_id, $this->process)) {
                app(ProcessRequests::class)->submit($this->process, $this->title().': '.($data['name'] ?? '#'.($row?->id ?? 'new')), null, ['record' => $this->record, 'id' => $row?->id, 'values' => $data], $row ? $this->record.':'.$row->id : null);
                $this->showModal = false;
                session()->flash('status', 'Sent for approval. It takes effect once it is approved.');

                return;
            }
        }
        DB::transaction(function () use (&$row, $data) {
            $row ? $row->update($data) : $row = $this->model()::create($data);
            $this->saved($row);
        });
        AuditLog::record($this->section().($this->editingId ? ' setup updated' : ' setup added'), $this->title(), '#'.$row->id);
        $this->showModal = false;
        session()->flash('status', 'Saved.');
    }

    protected function saved(Model $row): void {}

    private function section(): string
    {
        return str_starts_with(static::class, __NAMESPACE__) ? 'Leave' : 'Attendance';
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()->can($this->branch.'.delete'), 403);
        $row = $this->model()::findOrFail($id);
        try {
            DB::transaction(fn () => $row->delete());
        } catch (QueryException) {
            session()->flash('error', 'This is in use and cannot be deleted. Switch it off instead.');

            return;
        }
        AuditLog::record($this->section().' setup deleted', $this->title(), '#'.$id);
        session()->flash('status', 'Deleted.');
    }

    public function render()
    {
        return view($this->template(), [
            'branch' => $this->branch, 'section' => $this->section(), 'title' => $this->title(), 'subtitle' => $this->subtitle(), 'fields' => $this->fields(),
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
