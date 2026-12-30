<?php

namespace App\Livewire;

use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\Role;
use App\Services\ApprovalRouting;
use App\Support\RequiresPermission;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The steps of each workflow: who approves, in order, by type (not by name), who is asked when that type finds nobody,
 * and other steps for special cases. Edited as a draft, tried on a real employee, then published as a new version.
 */
class ApprovalRules extends Component
{
    #[Url]
    public string $workflow = 'leave_requests';

    /** @var array{steps: array<int, array>, cases: array<int, array>, required: bool, skip_duplicate: bool, reassign_pending: bool} */
    public array $form = [];

    public string $note = '';

    #[Locked]
    public bool $isDraft = false;

    public ?int $tryEmployee = null;

    /** @var array{days: string, leave_type: string, cancellation: string} */
    public array $try = ['days' => '1', 'leave_type' => '', 'cancellation' => 'no'];

    public function mount(): void
    {
        $this->load();
    }

    public function choose(string $workflow): void
    {
        abort_unless(array_key_exists($workflow, $this->workflows()), 404);
        $this->workflow = $workflow;
        $this->load();
    }

    /** @return array<string, array> workflows that can be set up (some are always decided by a Super Admin) */
    private function workflows(): array
    {
        return array_filter(config('approvals.workflows'), fn (array $def) => ! ($def['super_admin_only'] ?? false));
    }

    private function rule(): ApprovalRule
    {
        return app(ApprovalRouting::class)->rule(auth()->user()->company_id, $this->workflow);
    }

    private function load(): void
    {
        if (! array_key_exists($this->workflow, $this->workflows())) {
            $this->workflow = 'leave_requests';
        }
        $rule = $this->rule();
        $this->isDraft = $rule->draft !== null;
        $this->form = $rule->draft ?? $rule->definition();
        $this->note = '';
        $this->resetValidation();
    }

    #[RequiresPermission('approval_rules.update')]
    public function addStep(?int $case = null): void
    {
        $list = $case === null ? 'steps' : "cases.$case.steps";
        if (count(data_get($this->form, $list) ?? []) < config('approvals.max_steps') && data_get($this->form, $list) !== null) {
            data_set($this->form, $list, [...data_get($this->form, $list), ApprovalRule::step(['type' => 'hr_representative'])]);
        }
    }

    #[RequiresPermission('approval_rules.update')]
    public function removeStep(int $index, ?int $case = null): void
    {
        $list = $case === null ? 'steps' : "cases.$case.steps";
        $steps = data_get($this->form, $list) ?? [];
        if (count($steps) > 1) {
            unset($steps[$index]);
            data_set($this->form, $list, array_values($steps));
        }
    }

    #[RequiresPermission('approval_rules.update')]
    public function moveStep(int $index, ?int $case = null): void
    {
        $list = $case === null ? 'steps' : "cases.$case.steps";
        $steps = data_get($this->form, $list) ?? [];
        if ($index > 0 && isset($steps[$index])) {
            [$steps[$index - 1], $steps[$index]] = [$steps[$index], $steps[$index - 1]];
            data_set($this->form, $list, $steps);
        }
    }

    #[RequiresPermission('approval_rules.update')]
    public function addCase(): void
    {
        if (count($this->form['cases']) < 10) {
            $this->form['cases'][] = ['name' => '', 'field' => $this->workflows()[$this->workflow]['case_fields'][0], 'value' => '', 'steps' => [ApprovalRule::step(['type' => 'reporting_manager'])]];
        }
    }

    #[RequiresPermission('approval_rules.update')]
    public function removeCase(int $index): void
    {
        unset($this->form['cases'][$index]);
        $this->form['cases'] = array_values($this->form['cases']);
    }

    #[RequiresPermission('approval_rules.update')]
    public function saveDraft(): void
    {
        if (! ($definition = $this->checked())) {
            return;
        }
        $rule = $this->rule();
        if (! $rule->exists) {
            // Nothing saved yet: keep the shipped steps live while this draft is worked on.
            $rule->publish($rule->definition(), 'Built-in steps');
        }
        $rule->update(['draft' => $definition]);
        AuditLog::record('Approval workflow draft saved', 'Approval workflow', config("approvals.workflows.{$this->workflow}.label"));
        $this->load();
        session()->flash('status', 'Draft saved. Requests keep using the published steps until you publish it.');
    }

    #[RequiresPermission('approval_rules.update')]
    public function publish(): void
    {
        $this->validate(['note' => ['nullable', 'string', 'max:255']]);
        if (! ($definition = $this->checked())) {
            return;
        }
        $rule = $this->rule();
        $rule->publish($definition, trim($this->note) ?: null);
        AuditLog::record('Approval workflow published', 'Approval workflow', config("approvals.workflows.{$this->workflow}.label"), [
            'version' => $rule->version, 'steps' => $this->describe($definition['steps']), 'special cases' => count($definition['cases'])]
            + ($definition['required'] ? [] : ['approval' => 'switched off']) + ($rule->versions()->first()?->note ? ['note' => $rule->versions()->first()->note] : []));
        $this->load();
        session()->flash('status', "Version {$rule->version} published. It applies to requests sent from now on; requests already waiting keep their steps.");
    }

    #[RequiresPermission('approval_rules.update')]
    public function discardDraft(): void
    {
        $rule = $this->rule();
        if ($rule->exists) {
            $rule->update(['draft' => null]);
        }
        $this->load();
    }

    /** Put an earlier version in the editor. It goes live only when published. */
    #[RequiresPermission('approval_rules.update')]
    public function restore(int $version): void
    {
        $this->form = $this->rule()->versions()->where('version', $version)->firstOrFail()->definition;
        $this->note = 'Back to version '.$version;
        session()->flash('status', "Version $version is in the editor. Publish it to make it live.");
    }

    /** @param  array<int, array>  $steps */
    private function describe(array $steps): string
    {
        return collect($steps)->map(fn ($s) => config('approvals.approver_types')[$s['type']] ?? $s['type'])->implode(' → ');
    }

    /** The edited workflow, cleaned; null (with messages on the fields) when something is wrong. */
    private function checked(): ?array
    {
        $this->resetErrorBag();
        $companyId = auth()->user()->company_id;
        $types = config('approvals.approver_types');
        $steps = function (string $path, mixed $list) use ($companyId, $types): array {
            $list = array_values(is_array($list) ? $list : []);
            if ($list === [] || count($list) > config('approvals.max_steps')) {
                $this->addError($path, 'Use between 1 and '.config('approvals.max_steps').' steps.');
            }

            return collect($list)->map(function ($raw, $i) use ($path, $companyId, $types) {
                $step = ApprovalRule::step((array) $raw);
                foreach (['', 'fallback_'] as $prefix) {
                    $type = $step[$prefix.'type'];
                    if ($type === null ? $prefix === '' : ! isset($types[$type])) {
                        $this->addError("$path.$i.{$prefix}type", 'Choose who approves.');
                    }
                    if ($type === 'specific_employee' && ! Employee::withoutGlobalScopes()->where('company_id', $companyId)->whereKey($step[$prefix.'employee_id'])->whereNotNull('user_id')->exists()) {
                        $this->addError("$path.$i.{$prefix}employee_id", 'Choose an employee who can sign in.');
                    }
                    if ($type === 'system_role' && ! Role::withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)->whereKey($step[$prefix.'role_id'])->exists()) {
                        $this->addError("$path.$i.{$prefix}role_id", 'Choose the role.');
                    }
                }
                if ($step['fallback_type'] && $step['fallback_type'] === $step['type'] && ! in_array($step['type'], ['specific_employee', 'system_role'], true)) {
                    $this->addError("$path.$i.fallback_type", 'Choose someone other than the approver.');
                }

                return $step;
            })->all();
        };
        $def = config("approvals.workflows.{$this->workflow}");
        $form = $this->form;
        $out = ['steps' => $steps('form.steps', $form['steps'] ?? null), 'cases' => [],
            'required' => ($def['always'] ?? false) || (bool) ($form['required'] ?? true),
            'skip_duplicate' => (bool) ($form['skip_duplicate'] ?? true), 'reassign_pending' => (bool) ($form['reassign_pending'] ?? true)];
        foreach (array_slice(array_values($form['cases'] ?? []), 0, 10) as $i => $case) {
            $name = trim((string) ($case['name'] ?? ''));
            $field = (string) ($case['field'] ?? '');
            $value = $field === 'cancellation' ? 'yes' : trim((string) ($case['value'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) {
                $this->addError("form.cases.$i.name", 'Give this case a short name.');
            }
            $ok = in_array($field, $def['case_fields'], true) && match ($field) {
                'days' => is_numeric($value) && $value >= 0 && $value <= 365,
                'leave_type' => ctype_digit($value) && LeaveType::where('company_id', $companyId)->whereKey((int) $value)->exists(),
                'department' => ctype_digit($value) && Department::where('company_id', $companyId)->whereKey((int) $value)->exists(),
                'employment_type' => $value !== '' && mb_strlen($value) <= 60,
                default => true,
            };
            if (! $ok) {
                $this->addError("form.cases.$i.value", 'Complete the condition.');
            }
            $out['cases'][] = ['name' => $name, 'field' => $field, 'value' => $value, 'steps' => $steps("form.cases.$i.steps", $case['steps'] ?? null)];
        }

        return $this->getErrorBag()->isEmpty() ? $out : null;
    }

    /** What the steps in the editor would do for one employee. */
    private function trial(): ?array
    {
        $employee = $this->tryEmployee ? Employee::find($this->tryEmployee) : null;
        if (! $employee) {
            return null;
        }
        $routing = app(ApprovalRouting::class);
        $facts = ['days' => (float) $this->try['days'], 'leave_type' => $this->try['leave_type'] ?: null, 'cancellation' => $this->try['cancellation']];
        $steps = $routing->steps($employee, $this->workflow, $facts, $this->form);
        $super = $routing->goesToSuperAdmin($employee, $this->workflow);
        $always = config("approvals.workflows.{$this->workflow}.always");

        return ['steps' => ! $always && ! ($this->form['required'] ?? true) ? [] : $routing->preview($employee, $this->workflow, $steps), 'super' => $super,
            'case' => $super ? null : collect($this->form['cases'])->first(fn ($c) => $c['steps'] === $steps)['name'] ?? null];
    }

    public function render()
    {
        $rule = $this->rule();

        return view('livewire.approval-rules', [
            'rule' => $rule,
            'workflows' => $this->workflows(),
            'live' => collect($this->workflows())->map(fn ($def, $key) => app(ApprovalRouting::class)->rule(auth()->user()->company_id, $key)),
            'fixed' => array_diff_key(config('approvals.workflows'), $this->workflows()),
            'versions' => $rule->exists ? $rule->versions()->with('publisher')->limit(10)->get() : collect(),
            'canEdit' => auth()->user()->can('approval_rules.update'),
            'types' => config('approvals.approver_types'),
            'people' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code', 'user_id']),
            'roles' => Role::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'leaveTypes' => LeaveType::orderBy('name')->get(['id', 'name']),
            'employmentTypes' => Employee::whereNotNull('employment_type')->distinct()->orderBy('employment_type')->pluck('employment_type'),
            'trial' => $this->trial(),
        ]);
    }
}
