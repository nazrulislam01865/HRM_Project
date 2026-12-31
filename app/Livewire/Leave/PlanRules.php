<?php

namespace App\Livewire\Leave;

use App\Models\LeavePlan;
use App\Models\LeaveRule;
use App\Models\LeaveType;
use App\Services\Leave\Entitlements;
use Illuminate\Database\Eloquent\Model;

/** LA-04: the entitlement and request controls of each leave type in a plan. */
class PlanRules extends SetupPage
{
    protected string $branch = 'leave_plans';

    protected ?string $process = 'leave_policy';

    protected string $record = 'leave_rule';

    protected function model(): string
    {
        return LeaveRule::class;
    }

    protected function title(): string
    {
        return 'Plan rules';
    }

    protected function subtitle(): string
    {
        return 'Days and controls for one leave type in one plan. Changing a rule does not change days already granted.';
    }

    protected function isLive(Model|array $row): bool
    {
        return LeavePlan::whereKey($row['leave_plan_id'])->where('status', 'active')->exists();
    }

    protected function fields(): array
    {
        $plan = $this->form['leave_plan_id'] ?? null;

        return [
            'leave_plan_id' => ['label' => 'Plan', 'type' => 'select', 'options' => ['' => 'Choose…'] + LeavePlan::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['required', $this->inCompany('leave_plans')]],
            'leave_type_id' => ['label' => 'Leave type', 'type' => 'select', 'options' => ['' => 'Choose…'] + LeaveType::orderBy('name')->pluck('name', 'id')->all(),
                'rules' => ['required', $this->inCompany('leave_types'), $this->unique('leave_rules', 'leave_type_id')->where('leave_plan_id', (int) $plan)]],
            'annual_days' => ['label' => 'Days per year', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'min:0', 'max:365'], 'hint' => 'Empty: no quota (for example unpaid leave).'],
            'accrual' => ['label' => 'Given', 'type' => 'select', 'default' => 'annual', 'options' => ['annual' => 'All at the start of the year', 'monthly' => 'Month by month'], 'rules' => ['required', 'in:annual,monthly']],
            'prorate' => ['label' => 'Prorate for people who join during the year', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
            'carry_limit' => ['label' => 'Carry forward up to (days)', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'numeric', 'min:0', 'max:365']],
            'max_days' => ['label' => 'Longest single request (days)', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'min:0.5', 'max:365']],
            'count_off_days' => ['label' => 'Count weekends and holidays inside the range', 'type' => 'check', 'rules' => ['boolean']],
            'allow_backdated' => ['label' => 'Past dates allowed', 'type' => 'check', 'rules' => ['boolean']],
            'cancellable' => ['label' => 'Approved leave can be cancelled (with approval)', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    protected function rows()
    {
        return LeaveRule::with('plan', 'type')->orderBy('leave_plan_id')->orderBy('id')->get();
    }

    protected function columns(): array
    {
        return ['Plan' => fn ($r) => $r->plan?->name, 'Leave type' => fn ($r) => $r->type?->name, 'Days' => fn ($r) => $r->annual_days ?? 'No quota',
            'Given' => fn ($r) => ucfirst($r->accrual), 'Carry' => fn ($r) => $r->carry_limit, 'Max' => fn ($r) => $r->max_days ?? ''];
    }

    protected function saved(Model $row): void
    {
        app(Entitlements::class)->run(auth()->user()->company_id);
    }
}
