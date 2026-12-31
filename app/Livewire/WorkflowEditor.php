<?php

namespace App\Livewire;

use App\Models\ApprovalRule;
use App\Models\ApprovalRuleVersion;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Role;
use App\Services\ApprovalRouting;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One approval process: its levels, special cases and safeguards, a test run, and its published versions. */
class WorkflowEditor extends Component
{
    public string $process = '';

    #[Url(except: 'setup')]
    public string $tab = 'setup';

    public array $steps = [];

    public array $cases = [];

    public array $settings = [];

    /** Shown beside "Draft saved" until something changes again. */
    public bool $dirty = false;

    public string $testEmployee = '';

    public string $testDays = '3';

    public string $testType = '';

    public string $testAway = '';

    public ?int $versionId = null;

    public const TABS = ['setup' => 'Approval setup', 'test' => 'Test workflow', 'versions' => 'Version history'];

    /** Level types that stand for HR. */
    private const HR = ['hr_representative', 'hr_manager'];

    public function mount(string $process, ApprovalRouting $routing): void
    {
        abort_unless(config("approvals.processes.$process") !== null, 404);
        $this->process = $process;
        $rule = $routing->rule(auth()->user()->company_id, $process);
        $this->read($rule->draft ? ApprovalRule::clean($rule->draft) : $rule->definition());
        $this->testEmployee = (string) Employee::whereNotNull('user_id')->orderBy('display_name')->value('id');
    }

    private function read(array $definition): void
    {
        ['steps' => $this->steps, 'cases' => $this->cases, 'settings' => $this->settings] = $definition;
        $this->dirty = false;
    }

    public function updated(string $property): void
    {
        if (preg_match('/^(steps|cases|settings)\./', $property)) {
            $this->dirty = true;
            if (preg_match('/^cases\.(\d+)\.field$/', $property, $m)) {
                $this->cases[(int) $m[1]]['value'] = '';
            }
            if ($property === 'settings.applies') {
                $this->settings['applies_values'] = [];
            }
        }
    }

    /** $case: the number of the special case, or null for the normal path. */
    #[RequiresPermission('approval_rules.update')]
    public function addLevel(?int $case = null): void
    {
        $steps = $case === null ? $this->steps : $this->cases[$case]['steps'];
        if (count($steps) >= config('approvals.max_steps')) {
            return;
        }
        $steps[] = ApprovalRule::step(['type' => 'hr_representative', 'fallback_type' => 'hr_manager']);
        $this->write($case, $steps);
    }

    #[RequiresPermission('approval_rules.update')]
    public function removeLevel(int $level, ?int $case = null): void
    {
        $steps = $case === null ? $this->steps : $this->cases[$case]['steps'];
        if (count($steps) > 1) {
            unset($steps[$level]);
            $this->write($case, array_values($steps));
        }
    }

    private function write(?int $case, array $steps): void
    {
        $case === null ? $this->steps = $steps : $this->cases[$case]['steps'] = $steps;
        $this->dirty = true;
    }

    #[RequiresPermission('approval_rules.update')]
    public function addCase(): void
    {
        $this->cases[] = ['name' => '', 'field' => in_array($this->process, ['leave', 'leave_cancel'], true) ? 'days_over' : 'department', 'value' => '', 'action' => 'replace', 'steps' => [ApprovalRule::step(['type' => 'hr_representative', 'fallback_type' => 'hr_manager'])]];
        $this->dirty = true;
    }

    #[RequiresPermission('approval_rules.update')]
    public function removeCase(int $case): void
    {
        unset($this->cases[$case]);
        $this->cases = array_values($this->cases);
        $this->dirty = true;
    }

    /** Earlier (-1) or later (1): the first special case that fits is used. */
    #[RequiresPermission('approval_rules.update')]
    public function shiftCase(int $case, int $by): void
    {
        $to = $case + ($by < 0 ? -1 : 1);
        if (isset($this->cases[$case], $this->cases[$to])) {
            [$this->cases[$case], $this->cases[$to]] = [$this->cases[$to], $this->cases[$case]];
            $this->dirty = true;
        }
    }

    /** @return array{steps: array, cases: array, settings: array} */
    private function definition(): array
    {
        return ApprovalRule::clean(['steps' => $this->steps, 'cases' => $this->cases, 'settings' => $this->settings]);
    }

    private function check(): array
    {
        $company = auth()->user()->company_id;
        $types = array_keys(config('approvals.approver_types'));
        $level = fn (string $path) => [
            $path => ['required', 'array', 'min:1', 'max:'.config('approvals.max_steps')],
            "$path.*.type" => ['required', Rule::in($types)],
            "$path.*.fallback_type" => ['nullable', Rule::in($types)],
            "$path.*.employee_id" => ["required_if:$path.*.type,specific_employee", 'nullable', Rule::exists('employees', 'id')->where('company_id', $company)],
            "$path.*.role_id" => ["required_if:$path.*.type,system_role", 'nullable', Rule::exists('roles', 'id')->where('company_id', $company)],
            "$path.*.fallback_employee_id" => ["required_if:$path.*.fallback_type,specific_employee", 'nullable', Rule::exists('employees', 'id')->where('company_id', $company)],
            "$path.*.fallback_role_id" => ["required_if:$path.*.fallback_type,system_role", 'nullable', Rule::exists('roles', 'id')->where('company_id', $company)],
            "$path.*.hours" => ['required', 'integer', 'min:1', 'max:720'],
            "$path.*.group_mode" => ['required', Rule::in(array_keys(config('approvals.group_modes')))],
            "$path.*.escalate_to" => ['required', Rule::in(array_keys(config('approvals.escalate_to')))],
        ];
        $this->validate($level('steps') + $level('cases.*.steps') + [
            'cases.*.field' => ['required', Rule::in(array_keys(config('approvals.case_fields')))],
            'cases.*.value' => ['required', 'max:60'],
            'cases.*.action' => ['required', Rule::in(array_keys(config('approvals.case_actions')))],
            'settings.applies' => ['required', Rule::in(array_keys(config('approvals.applies')))],
            'settings.applies_values' => in_array($this->settings['applies'], ['departments', 'offices', 'employees'], true) ? ['required', 'array', 'min:1'] : [],
            'settings.from' => ['nullable', 'date'],
            'settings.missing' => ['required', Rule::in(array_keys(config('approvals.missing')))],
            'settings.reject' => ['required', Rule::in(array_keys(config('approvals.reject')))],
        ], ['required' => 'Please complete this field.', 'required_if' => 'Please choose one.', 'cases.*.value.required' => 'Say when this special case applies.']);
        foreach ($this->cases as $i => $case) {
            if (str_starts_with($case['field'], 'days_') && (! is_numeric($case['value']) || (float) $case['value'] <= 0)) {
                throw ValidationException::withMessages(["cases.$i.value" => 'Enter a number of days.']);
            }
        }
        $definition = $this->definition();
        foreach ($definition['cases'] as $i => $case) {
            if ($case['action'] === 'add' && count($definition['steps']) + count($case['steps']) > config('approvals.max_steps')) {
                throw ValidationException::withMessages(["cases.$i.action" => 'A request can take at most '.config('approvals.max_steps').' levels.']);
            }
        }

        return $definition;
    }

    /** Attendance deductions are never finalized without HR, on any path. */
    private function ensureHr(array $definition): void
    {
        $admin = Role::where('slug', 'admin')->value('id');
        $isHr = fn (array $steps) => collect($steps)->contains(fn ($s) => in_array($s['type'], self::HR, true) || ($s['type'] === 'group' && $s['group'] === 'hr') || ($s['type'] === 'system_role' && $s['role_id'] === $admin));
        $paths = [$definition['steps'], ...collect($definition['cases'])->where('action', 'replace')->pluck('steps')];
        if ((config("approvals.processes.{$this->process}.locked") ?? false) && ! collect($paths)->every($isHr)) {
            throw ValidationException::withMessages(['process' => 'Every path of this process needs an HR approval level.']);
        }
    }

    #[RequiresPermission('approval_rules.update')]
    public function saveDraft(ApprovalRouting $routing): void
    {
        $rule = $routing->rule(auth()->user()->company_id, $this->process);
        $rule->keep(['draft' => $this->check()]);
        $this->dirty = false;
        AuditLog::record('Approval workflow draft saved', 'Approval workflow', config("approvals.processes.{$this->process}.label"));
        session()->flash('status', $rule->is_published ? 'Draft saved. The published version stays in effect until you publish.' : 'Draft saved. It has no effect until you publish.');
    }

    #[RequiresPermission('approval_rules.update')]
    public function publish(ApprovalRouting $routing): void
    {
        $definition = $this->check();
        $this->ensureHr($definition);
        $rule = $routing->rule(auth()->user()->company_id, $this->process);
        $rule->publish($definition);
        $this->read($rule->definition());
        AuditLog::record('Approval workflow published', 'Approval workflow', config("approvals.processes.{$this->process}.label"), ['version' => $rule->version, 'path' => implode(' › ', array_map(fn ($s) => $routing->stepLabel($s), $definition['steps']))]);
        session()->flash('status', 'Published as version '.$rule->version.($definition['settings']['from'] > today()->toDateString() ? '. It starts on '.$definition['settings']['from'].'.' : '. New requests use it now; requests already sent keep their route.'));
    }

    public function showVersion(?int $id = null): void
    {
        $this->versionId = $id;
    }

    /** Which levels a request of the chosen employee would take, with the setup on screen. */
    private function test(ApprovalRouting $routing): ?array
    {
        $employee = $this->testEmployee !== '' ? Employee::with('department', 'manager')->find((int) $this->testEmployee) : null;
        if (! $employee) {
            return null;
        }
        $definition = $this->definition();
        $applies = $routing->applies($definition['settings'], $employee);
        if (! $applies) {
            $definition = ApprovalRule::shipped($employee->company_id, $this->process)->definition();
        }
        $steps = $routing->steps($employee, $this->process, ['days' => is_numeric($this->testDays) ? (float) $this->testDays : null, 'leave_type' => (int) $this->testType ?: null], $definition);

        return ['employee' => $employee, 'applies' => $applies, 'special' => $steps !== $definition['steps'],
            'levels' => $routing->preview($employee, $this->process, $steps, array_filter([$employee->user_id]), $definition['settings'], array_filter([(int) $this->testAway]))];
    }

    public function render(ApprovalRouting $routing)
    {
        $rule = $routing->rule(auth()->user()->company_id, $this->process);
        $employees = Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code', 'user_id']);

        return view('livewire.workflow-editor', [
            'def' => config("approvals.processes.{$this->process}"), 'rule' => $rule, 'canEdit' => auth()->user()->can('approval_rules.update'), 'routing' => $routing,
            'employees' => $employees, 'roles' => Role::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'choices' => ['leave_type' => LeaveType::orderBy('name')->pluck('name', 'id'), 'department' => Department::orderBy('name')->pluck('name', 'id'), 'position' => Position::orderBy('name')->pluck('name', 'id'),
                'employment_type' => collect(Employee::EMPLOYMENT_TYPES)->mapWithKeys(fn ($t) => [$t => $t]), 'offices' => Employee::whereNotNull('office_city')->distinct()->orderBy('office_city')->pluck('office_city', 'office_city')],
            'result' => $this->tab === 'test' ? $this->test($routing) : null,
            'versions' => $this->tab === 'versions' && $rule->exists ? $rule->versions()->get() : collect(),
            'shown' => $this->versionId && $rule->exists ? ApprovalRuleVersion::where('approval_rule_id', $rule->id)->find($this->versionId) : null,
        ]);
    }
}
