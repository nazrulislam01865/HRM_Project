<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ApprovalRouting;
use App\Services\SlaEngine;
use App\Support\Access;
use Livewire\Component;

/** Where access and approvals stand, and what still needs attention. */
class AccessOverview extends Component
{
    public function render(ApprovalRouting $routing, SlaEngine $sla, AccessControl $access)
    {
        $company = auth()->user()->company;
        $clock = $sla->clock($company);
        $states = ApprovalAssignment::with('employee')->where('status', 'pending')->whereNotNull('process')->get()->map(fn ($a) => $sla->state($a, $clock))->countBy();
        $users = User::with('role')->where('company_id', $company->id)->where('is_active', true)->get();
        $workflows = collect(config('approvals.processes'))->map(fn ($def, $key) => ApprovalRules::stateOf($routing->rule($company->id, $key)))->countBy();

        return view('livewire.access-overview', [
            'people' => $users->count(), 'without' => $users->filter(fn ($u) => $access->rolesOf($u)->isEmpty())->count(),
            'roles' => Role::where('is_active', true)->count(), 'actions' => count(Access::catalog()),
            'published' => $workflows['published'] ?? 0, 'drafts' => $workflows['draft'] ?? 0,
            'overdue' => $states['overdue'] ?? 0, 'blocked' => $states['blocked'] ?? 0,
            'recent' => AuditLog::whereIn('record_type', ['Role', 'User', 'Approval', 'Approval workflow'])->latest('created_at')->latest('id')->limit(5)->get(),
        ]);
    }
}
