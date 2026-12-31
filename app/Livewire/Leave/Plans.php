<?php

namespace App\Livewire\Leave;

use App\Models\LeavePlan;
use App\Services\Leave\Entitlements;
use Illuminate\Database\Eloquent\Model;

/** LA-04: leave plans. */
class Plans extends SetupPage
{
    protected string $branch = 'leave_plans';

    protected ?string $process = 'leave_policy';

    protected string $record = 'leave_plan';

    protected function model(): string
    {
        return LeavePlan::class;
    }

    protected function title(): string
    {
        return 'Leave plans';
    }

    protected function subtitle(): string
    {
        return 'A plan is a set of leave rules. Add its rules under Plan rules, then assign it.';
    }

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100', $this->unique('leave_plans', 'name')]],
            'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'default' => today()->startOfYear()->toDateString(), 'rules' => ['required', 'date']],
            'status' => ['label' => 'Status', 'type' => 'select', 'default' => 'draft', 'options' => ['draft' => 'Draft', 'active' => 'Active', 'inactive' => 'Inactive'], 'rules' => ['required', 'in:draft,active,inactive']],
        ];
    }

    protected function isLive(Model|array $row): bool
    {
        return $row['status'] === 'active';
    }

    protected function columns(): array
    {
        return ['Plan' => fn ($r) => $r->name, 'Effective from' => fn ($r) => $r->effective_from->format('d M Y'),
            'Rules' => fn ($r) => $r->rules()->count(), 'Status' => fn ($r) => ucfirst($r->status)];
    }

    protected function saved(Model $row): void
    {
        app(Entitlements::class)->run(auth()->user()->company_id);
    }
}
