<?php

namespace App\Livewire;

use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Role;
use App\Services\ApprovalRouting;
use App\Support\RequiresPermission;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Pick, per workflow, who approves by type (not by name) and who is asked when that type finds nobody. */
class ApprovalRules extends Component
{
    public string $workflow = 'profile_changes';

    public string $type = 'hr_representative';

    public ?int $employeeId = null;

    public ?int $roleId = null;

    public string $fallbackType = '';

    public ?int $fallbackEmployeeId = null;

    public ?int $fallbackRoleId = null;

    public bool $reassign = true;

    public function mount(): void
    {
        $this->load();
    }

    public function updatedWorkflow(): void
    {
        $this->load();
    }

    private function load(): void
    {
        $rule = app(ApprovalRouting::class)->rule(auth()->user()->company_id, $this->workflow);
        $this->type = $rule->approver_type;
        $this->employeeId = $rule->approver_employee_id;
        $this->roleId = $rule->approver_role_id;
        $this->fallbackType = $rule->fallback_type ?? '';
        $this->fallbackEmployeeId = $rule->fallback_employee_id;
        $this->fallbackRoleId = $rule->fallback_role_id;
        $this->reassign = $rule->reassign_pending ?? true;
        $this->resetValidation();
    }

    #[RequiresPermission('approval_rules.update')]
    public function save(): void
    {
        $types = array_keys(config('approvals.approver_types'));
        $companyId = auth()->user()->company_id;
        $this->validate([
            'workflow' => ['required', Rule::in(array_keys(config('approvals.workflows')))],
            'type' => ['required', Rule::in($types)],
            'employeeId' => [Rule::requiredIf($this->type === 'specific_employee'), 'nullable', Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'roleId' => [Rule::requiredIf($this->type === 'system_role'), 'nullable', Rule::exists('roles', 'id')->where('company_id', $companyId)],
            'fallbackType' => ['nullable', Rule::in($types), 'different:type'],
            'fallbackEmployeeId' => [Rule::requiredIf($this->fallbackType === 'specific_employee'), 'nullable', Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'fallbackRoleId' => [Rule::requiredIf($this->fallbackType === 'system_role'), 'nullable', Rule::exists('roles', 'id')->where('company_id', $companyId)],
        ], ['employeeId.required' => 'Choose the employee.', 'roleId.required' => 'Choose the role.', 'fallbackEmployeeId.required' => 'Choose the employee.',
            'fallbackRoleId.required' => 'Choose the role.', 'fallbackType.different' => 'The fallback must be a different type from the approver.']);

        $rule = ApprovalRule::updateOrCreate(['company_id' => $companyId, 'workflow' => $this->workflow], [
            'approver_type' => $this->type,
            'approver_employee_id' => $this->type === 'specific_employee' ? $this->employeeId : null,
            'approver_role_id' => $this->type === 'system_role' ? $this->roleId : null,
            'fallback_type' => $this->fallbackType ?: null,
            'fallback_employee_id' => $this->fallbackType === 'specific_employee' ? $this->fallbackEmployeeId : null,
            'fallback_role_id' => $this->fallbackType === 'system_role' ? $this->fallbackRoleId : null,
            'reassign_pending' => $this->reassign,
        ]);
        AuditLog::record('Approver rule saved', 'Approval workflow', config("approvals.workflows.{$this->workflow}.label"), [
            'approver' => config('approvals.approver_types')[$rule->approver_type], 'fallback' => $rule->fallback_type ? config('approvals.approver_types')[$rule->fallback_type] : 'Super Admin',
            'reassign waiting requests' => $rule->reassign_pending ? 'yes' : 'no']);
        session()->flash('status', 'Approver rule saved. It applies to requests sent from now on.');
    }

    public function render()
    {
        return view('livewire.approval-rules', [
            'rules' => ApprovalRule::get()->keyBy('workflow'),
            'people' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'roles' => Role::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
