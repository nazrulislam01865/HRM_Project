<?php

use App\Models\ProfileChangeRequest;
use App\Models\UserRole;

/*
| Approval workflows that delegation and SLA / auto-escalation apply to.
| To bring a new module under these rules (leave, expense, recruitment...), add one entry here:
|  - 'keys'      permissions a delegate temporarily receives while covering for an approver
|  - 'delegable' false keeps the workflow out of delegation (Super Admin decisions are never delegated)
|  - 'pending'   the model and where its waiting items are, so the SLA check can find them
*/
return [
    'workflows' => [
        'profile_changes' => [
            'label' => 'Profile correction requests',
            'module' => 'Core HR',
            'keys' => ['profile_changes.view', 'profile_changes.approve'],
            'delegable' => true,
            'model' => ProfileChangeRequest::class,
            'pending' => ['status' => 'pending'],
            'auto_reject' => true,
            'employee_column' => 'employee_id',
            'url' => '/profile-changes',
        ],
        'role_requests' => [
            'label' => 'Role requests',
            'module' => 'Access control',
            'keys' => [],
            'delegable' => false,
            'model' => UserRole::class,
            'pending' => ['status' => 'pending'],
            'employee_column' => null,
            'url' => '/access-approvals',
        ],
    ],

    // Who can be named as the approver of a workflow. The system reads the requester's own record to find the person.
    'approver_types' => [
        'reporting_manager' => 'Reporting Manager',
        'second_level_manager' => 'Second-level Manager',
        'department_head' => 'Department Head',
        'specific_employee' => 'Specific Employee',
        'system_role' => 'System Role',
        'hr_representative' => 'HR Representative',
    ],

    // Where an overdue item goes. hr = everyone who holds the approve permission for that workflow.
    'escalate_to' => [
        'hod' => 'Department Head (HOD)',
        'backup_hod' => 'Backup / Acting HOD',
        'hr' => 'HR approvers',
    ],

    'defaults' => ['skip_weekends' => true, 'warn_enabled' => true, 'warn_before_hours' => 4, 'log_to_audit' => true, 'auto_reject' => false, 'holidays' => []],
];
