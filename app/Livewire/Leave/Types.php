<?php

namespace App\Livewire\Leave;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Model;

/** LA-01: leave categories. */
class Types extends SetupPage
{
    protected string $branch = 'leave_types';

    protected function model(): string
    {
        return LeaveType::class;
    }

    protected function title(): string
    {
        return 'Leave types';
    }

    protected function subtitle(): string
    {
        return 'Categories of leave. Days are set in a leave plan, not here.';
    }

    protected function isLive(Model|array $row): bool
    {
        return (bool) $row['is_active'];
    }

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100']],
            'code' => ['label' => 'Code', 'type' => 'text', 'rules' => ['required', 'alpha_num', 'max:10', $this->unique('leave_types', 'code')]],
            'payment' => ['label' => 'Payment', 'type' => 'select', 'default' => 'paid', 'options' => ['paid' => 'Paid', 'unpaid' => 'Unpaid'], 'rules' => ['required', 'in:paid,unpaid']],
            'half_day' => ['label' => 'Half days allowed', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
            'notice_days' => ['label' => 'Days of notice needed', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:365']],
            'evidence_after_days' => ['label' => 'Evidence needed above this many days', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0', 'max:365'], 'hint' => 'Empty: never.'],
            'is_active' => ['label' => 'Active', 'type' => 'check', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    protected function columns(): array
    {
        return ['Code' => fn ($r) => $r->code, 'Name' => fn ($r) => $r->name, 'Payment' => fn ($r) => ucfirst($r->payment),
            'Half day' => fn ($r) => $r->half_day ? 'Yes' : 'No', 'Notice' => fn ($r) => $r->notice_days.' d', 'Status' => fn ($r) => $r->is_active ? 'Active' : 'Inactive'];
    }
}
