<?php

use App\Models\AttendanceCorrection;
use App\Models\BalanceAdjustment;
use App\Models\LeaveRequest;
use App\Models\ProcessRequest;
use App\Models\ProfileChangeRequest;
use App\Models\WfhRequest;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\WfhRequests;
use App\Services\Leave\BalanceAdjustmentHandler;
use App\Services\Leave\LeaveRequestHandler;
use App\Services\ProcessRequests;

/*
| 'processes'  what can be approved, one entry per row of Approval Workflows: the item whose Approve, Reject and Request
|              information actions decide it, and the shipped levels used until someone publishes others.
|              'draft' = ships unpublished: it needs no approval until a workflow is published. 'locked' = always approved, with HR.
| 'workflows'  how a request of a module is stored and decided: 'handler' applies the decision, 'model' and 'pending' find
|              what is waiting. Requests without a model of their own are App\Models\ProcessRequest.
*/
$manager = ['type' => 'reporting_manager', 'fallback_type' => 'department_head'];
$hr = ['type' => 'hr_representative', 'fallback_type' => 'hr_manager'];
$hrManager = ['type' => 'hr_manager', 'fallback_type' => 'hr_representative'];
$people = 'Employee & Onboarding';
$leave = 'Leave Management';
$attendance = 'Attendance Management';

return [
    'processes' => [
        'onboarding' => ['code' => 'WF-01', 'label' => 'Employee Onboarding', 'module' => $people, 'item' => 'employee_onboarding', 'submit' => 'create', 'steps' => [$manager, $hr], 'url' => 'employees'],
        'personal_change' => ['code' => 'WF-02', 'label' => 'Personal Information Change', 'module' => $people, 'item' => 'personal_information', 'submit' => 'request_change', 'steps' => [$hr], 'url' => 'my-profile'],
        'employment_change' => ['code' => 'WF-03', 'label' => 'Employment Information Change', 'module' => $people, 'item' => 'employment_information', 'submit' => 'request_change', 'steps' => [['type' => 'department_head', 'fallback_type' => 'hr_manager'], $hr], 'url' => 'employees'],
        'document_change' => ['code' => 'WF-04', 'label' => 'Employee Document Change', 'module' => $people, 'item' => 'employee_uploads', 'submit' => 'upload', 'steps' => [$hr], 'draft' => true, 'url' => 'my-profile'],
        'leave' => ['code' => 'WF-05', 'label' => 'Leave Application', 'module' => $leave, 'item' => 'leave_application', 'submit' => 'apply', 'steps' => [$manager, $hr], 'url' => 'leave.mine'],
        'leave_cancel' => ['code' => 'WF-06', 'label' => 'Leave Cancellation', 'module' => $leave, 'item' => 'leave_application', 'submit' => 'cancel', 'steps' => [$manager], 'url' => 'leave.mine'],
        'balance_adjustment' => ['code' => 'WF-07', 'label' => 'Leave Balance Adjustment', 'module' => $leave, 'item' => 'leave_ledger_balance', 'submit' => 'adjust', 'steps' => [$hrManager, $hr], 'url' => 'leave.adjustments'],
        'leave_policy' => ['code' => 'WF-08', 'label' => 'Leave Policy Publication', 'module' => $leave, 'item' => 'leave_policy_publication', 'submit' => 'approve', 'steps' => [$hrManager], 'draft' => true, 'url' => 'leave.plans'],
        'attendance_correction' => ['code' => 'WF-09', 'label' => 'Attendance Correction', 'module' => $attendance, 'item' => 'attendance_correction', 'submit' => 'request', 'steps' => [$manager, $hr], 'url' => 'attendance.history'],
        'attendance_regularization' => ['code' => 'WF-10', 'label' => 'Attendance Regularization', 'module' => $attendance, 'item' => 'attendance_regularization', 'submit' => 'request', 'steps' => [$manager], 'url' => 'attendance.wfh'],
        'deduction' => ['code' => 'WF-11', 'label' => 'Attendance Deduction Finalization', 'module' => $attendance, 'item' => 'violations_adjustments', 'submit' => 'finalize', 'steps' => [$hr, $hrManager], 'locked' => true, 'url' => 'attendance.violations'],
        'attendance_policy' => ['code' => 'WF-12', 'label' => 'Attendance Policy Publication', 'module' => $attendance, 'item' => 'attendance_policy_publication', 'submit' => 'approve', 'steps' => [$hrManager], 'draft' => true, 'url' => 'attendance.policies'],
        'closing' => ['code' => 'WF-13', 'label' => 'Monthly Attendance Closing', 'module' => $attendance, 'item' => 'monthly_attendance_closing', 'submit' => 'lock', 'steps' => [$hr, $hrManager], 'url' => 'attendance.closing'],
        'payroll' => ['code' => 'WF-14', 'label' => 'Payroll Handoff', 'module' => $attendance, 'item' => 'payroll_handoff', 'submit' => 'review', 'steps' => [$hrManager], 'url' => 'attendance.payroll'],
    ],

    'workflows' => [
        'profile_changes' => ['model' => ProfileChangeRequest::class, 'pending' => ['status' => 'pending']],
        'leave_requests' => ['handler' => LeaveRequestHandler::class, 'model' => LeaveRequest::class, 'pending' => ['status' => ['pending', 'cancel_pending']]],
        'balance_adjustments' => ['handler' => BalanceAdjustmentHandler::class, 'model' => BalanceAdjustment::class, 'pending' => ['status' => 'pending']],
        'attendance_corrections' => ['handler' => Corrections::class, 'model' => AttendanceCorrection::class, 'pending' => ['status' => 'pending']],
        'wfh_requests' => ['handler' => WfhRequests::class, 'model' => WfhRequest::class, 'pending' => ['status' => 'pending']],
        'process_requests' => ['handler' => ProcessRequests::class, 'model' => ProcessRequest::class, 'pending' => ['status' => 'pending']],
    ],

    'modes' => ['approval' => 'Approval required', 'direct' => 'Direct processing', 'disabled' => 'Disabled'],

    // Who can be named at a level. The system reads the employee's own record to find the person.
    'approver_types' => [
        'reporting_manager' => 'Reporting Manager',
        'second_level_manager' => 'Next-level Manager',
        'department_head' => 'Department Head',
        'branch_manager' => 'Branch Manager',
        'hr_representative' => 'HR Administrator',
        'hr_manager' => 'HR Manager',
        'system_role' => 'Specific role',
        'specific_employee' => 'Specific user',
        'group' => 'Approval group',
    ],

    'groups' => ['hr' => 'HR Review Group', 'management' => 'Management Review Group'],

    'group_modes' => ['any' => 'Any one', 'all' => 'All members'],

    'escalate_to' => ['hr_representative' => 'HR Administrator', 'second_level_manager' => 'Next-level Manager', 'hr_manager' => 'HR Manager', 'department_head' => 'Department Head'],

    'max_steps' => 5,

    'level' => ['hours' => 24, 'escalate_to' => 'hr_representative', 'group' => 'hr', 'group_mode' => 'any'],

    // WHEN of a special case.
    'case_fields' => [
        'days_over' => 'Leave duration is more than',
        'days_up_to' => 'Leave duration is up to',
        'days_exactly' => 'Leave duration is exactly',
        'leave_type' => 'Leave type is',
        'department' => 'Department is',
        'employment_type' => 'Employee type is',
        'position' => 'Employee designation is',
    ],

    // THEN of a special case.
    'case_actions' => ['replace' => 'Use a different path', 'add' => 'Add another approver'],

    'applies' => ['all' => 'All employees', 'permanent' => 'Permanent employees', 'probation' => 'Probationary employees',
        'departments' => 'Selected department', 'offices' => 'Selected branch', 'employees' => 'Custom employee group'],

    'missing' => ['hold' => 'Hold and notify HR', 'second_level_manager' => 'Next-level Manager', 'hr_representative' => 'HR Administrator'],

    'reject' => ['return' => 'Return to requester', 'close' => 'Close request'],

    'settings' => ['duplicate' => true, 'escalate' => true, 'missing' => 'hold', 'reject' => 'return', 'applies' => 'all', 'applies_values' => [], 'from' => null],

    // The clock of the levels.
    'defaults' => ['skip_weekends' => true, 'warn_before_hours' => 4, 'holidays' => []],
];
