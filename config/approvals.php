<?php

use App\Models\AttendanceCorrection;
use App\Models\BalanceAdjustment;
use App\Models\LeaveRequest;
use App\Models\ProfileChangeRequest;
use App\Models\UserRole;
use App\Models\WfhRequest;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\WfhRequests;
use App\Services\Leave\BalanceAdjustmentHandler;
use App\Services\Leave\LeaveRequestHandler;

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
            'own' => true,
            'super_admin_for_heads' => true,
            'case_fields' => ['department', 'employment_type'],
            'employee_column' => 'employee_id',
            'url' => '/profile-changes',
        ],
        // 'default_steps' and 'default_cases' decide until a workflow is saved (one step to HR when left out);
        // 'hr_key' narrows the HR pool to approvers who also hold that permission; 'handler' applies the decision;
        // 'super_admin_for_heads': a Department Head's own request goes to a Super Admin, as an HR approver's always does;
        // 'case_fields' are the facts a special case can look at; 'maker' is the column of the person who asked, who never
        // decides it; 'own' = the employee sends it and follows it under My requests; 'always' = can never be skipped.
        'leave_requests' => [
            'label' => 'Leave requests',
            'module' => 'Leave',
            'keys' => ['leave_requests.view', 'leave_requests.approve'],
            'delegable' => true,
            'default_steps' => [['type' => 'reporting_manager', 'fallback_type' => 'hr_representative'], ['type' => 'hr_representative']],
            'default_cases' => [['name' => 'Cancelling approved leave', 'field' => 'cancellation', 'value' => 'yes', 'steps' => [['type' => 'reporting_manager', 'fallback_type' => 'hr_representative']]]],
            'hr_key' => 'leave_setup.update',
            'own' => true,
            'super_admin_for_heads' => true,
            'case_fields' => ['days', 'leave_type', 'cancellation', 'department', 'employment_type'],
            'handler' => LeaveRequestHandler::class,
            'model' => LeaveRequest::class,
            'pending' => ['status' => ['pending', 'cancel_pending']],
            'since' => 'waiting_since',
            'employee_column' => 'employee_id',
            'url' => '/approvals',
        ],
        'balance_adjustments' => [
            'label' => 'Leave balance adjustments',
            'module' => 'Leave',
            'keys' => ['balance_adjustments.view', 'balance_adjustments.approve'],
            'delegable' => false,
            'hr_key' => 'balance_adjustments.approve',
            'maker' => 'maker_id',
            'always' => true,
            'case_fields' => ['days', 'leave_type', 'department', 'employment_type'],
            'handler' => BalanceAdjustmentHandler::class,
            'model' => BalanceAdjustment::class,
            'pending' => ['status' => 'pending'],
            'employee_column' => 'employee_id',
            'url' => '/approvals',
        ],
        'attendance_corrections' => [
            'label' => 'Attendance corrections',
            'module' => 'Attendance',
            'keys' => ['attendance_corrections.view', 'attendance_corrections.approve'],
            'delegable' => true,
            'default_steps' => [['type' => 'reporting_manager', 'fallback_type' => 'hr_representative']],
            'hr_key' => 'attendance_setup.update',
            'own' => true,
            'super_admin_for_heads' => true,
            'case_fields' => ['department', 'employment_type'],
            'handler' => Corrections::class,
            'model' => AttendanceCorrection::class,
            'pending' => ['status' => 'pending'],
            'employee_column' => 'employee_id',
            'url' => '/approvals',
        ],
        'wfh_requests' => [
            'label' => 'Work from home requests',
            'module' => 'Attendance',
            'keys' => ['wfh_requests.view', 'wfh_requests.approve'],
            'delegable' => true,
            'default_steps' => [['type' => 'reporting_manager', 'fallback_type' => 'hr_representative']],
            'hr_key' => 'attendance_setup.update',
            'own' => true,
            'super_admin_for_heads' => true,
            'case_fields' => ['days', 'department', 'employment_type'],
            'handler' => WfhRequests::class,
            'model' => WfhRequest::class,
            'pending' => ['status' => 'pending'],
            'employee_column' => 'employee_id',
            'url' => '/approvals',
        ],
        'role_requests' => [
            'label' => 'Role requests',
            'module' => 'Access control',
            'keys' => [],
            'delegable' => false,
            'super_admin_only' => true,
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
        'super_admin' => 'Super Admin',
    ],

    'max_steps' => 5,

    // What a special case can look at.
    'case_fields' => [
        'days' => 'Number of days is more than',
        'leave_type' => 'Leave type is',
        'cancellation' => 'It cancels approved leave',
        'department' => 'Department is',
        'employment_type' => 'Employment type is',
    ],

    // Where an overdue item goes. hr = everyone who holds the approve permission for that workflow.
    'escalate_to' => [
        'hod' => 'Department Head (HOD)',
        'backup_hod' => 'Backup / Acting HOD',
        'hr' => 'HR approvers',
    ],

    'defaults' => ['skip_weekends' => true, 'warn_enabled' => true, 'warn_before_hours' => 4, 'log_to_audit' => true, 'auto_reject' => false, 'holidays' => []],
];
