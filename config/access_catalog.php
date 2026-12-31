<?php

/*
| What a role can be given: module -> group -> item -> actions. This is the list on Roles & Permissions.
| A role stores one data scope for each action it holds, under the key "<item>.<action>".
|
| Each action names the permission keys (config/access.php) it opens in the app:
|  - "~key"  opens at any scope, "Self only" included (a person's own leave, attendance, profile);
|  - "key"   opens only when the scope reaches further than the person themself;
|  - none    is checked by its own item key: approve, reject and request information (App\Services\ApprovalRouting).
*/

$approve = ['Reject' => '', 'Request information' => ''];

return [
    'Employee & Onboarding' => [
        'Organization master' => [
            'departments_positions' => ['Departments & positions', ['View' => 'org_structure.view', 'Create' => 'org_structure.create', 'Edit' => 'org_structure.update', 'Deactivate' => 'org_structure.delete', 'Export' => 'org_structure.export']],
            'grades_master' => ['Grades master', ['View' => 'grades.view', 'Create' => 'grades.create', 'Edit' => 'grades.update', 'Deactivate' => 'grades.delete']],
            'department_heads' => ['Department heads', ['View' => 'department_heads.view', 'Assign' => 'department_heads.update', 'Edit' => 'department_heads.update']],
        ],
        'Employee management' => [
            'employee_directory' => ['Employee directory', ['View' => '~directory.view', 'Create' => 'add_employee.create imports.create', 'Edit' => 'role_assignments.view role_assignments.update reporting_lines.view reporting_lines.update', 'Deactivate' => 'work_details.archive', 'Export' => 'directory.export reporting_lines.export reports.view reports.export']],
            'employee_onboarding' => ['Employee onboarding', ['View' => 'onboarding.view', 'Create' => 'add_employee.create', 'Complete' => 'add_employee.invite', 'Reopen' => 'add_employee.invite', 'Approve' => ''] + $approve],
            'personal_information' => ['Personal information', ['View' => 'employee_profiles.view profile_changes.view', 'Edit' => '~profile.update', 'Request change' => '~profile.update', 'Approve' => 'profile_changes.approve'] + $approve],
            'employment_information' => ['Employment information', ['View' => 'employee_profiles.view', 'Edit' => 'work_details.update', 'Request change' => 'work_details.update', 'Approve' => ''] + $approve],
            'education_work_history' => ['Education & work history', ['View' => '', 'Create' => '~profile.update', 'Edit' => '~profile.update', 'Delete' => '~profile.update', 'Request change' => '~profile.update']],
            'my_team' => ['My team', ['View' => '']],
            'notifications_sent_emails' => ['Notifications & sent emails', ['View' => 'sent_emails.view', 'Send' => '', 'Retry' => '']],
        ],
        'Documents' => [
            'employee_uploads' => ['Employee uploads', ['View' => '', 'Upload' => '~profile.update', 'Download' => '', 'Delete' => '~profile.update', 'Approve' => ''] + $approve],
            'document_setup' => ['Document setup', ['View' => 'document_setup.view', 'Create' => 'document_setup.create', 'Edit' => 'document_setup.update', 'Deactivate' => 'document_setup.delete']],
            'document_requirements' => ['Document requirements', ['View' => 'document_requirements.view', 'Configure' => 'document_requirements.update', 'Publish' => 'document_requirements.update']],
            'document_categories_types' => ['Document categories & types', ['View' => 'document_types.view', 'Create' => 'document_types.create', 'Edit' => 'document_types.update', 'Deactivate' => 'document_types.delete']],
            'hr_document_templates' => ['HR document templates', ['View' => 'templates.view', 'Create' => 'templates.create', 'Edit' => 'templates.update', 'Publish' => 'templates.publish', 'Archive' => 'templates.update']],
            'hr_document_assignment' => ['HR document assignment', ['View' => 'tracking.view', 'Assign' => 'assign.create', 'Review' => 'tracking.update', 'Send' => 'assign.create', 'Revoke' => 'tracking.update tracking.delete']],
            'my_hr_documents' => ['My HR documents', ['View' => '', 'Acknowledge' => '', 'Sign' => '', 'Download' => '']],
            'document_tracking' => ['Document tracking', ['View' => 'tracking.view', 'Export' => 'tracking.export', 'Send reminder' => 'tracking.update']],
        ],
    ],
    'Leave Management' => [
        'Foundation & policy' => [
            'leave_type_master' => ['Leave type master', ['View' => 'leave_types.view', 'Create' => 'leave_types.create', 'Edit' => 'leave_types.update', 'Deactivate' => 'leave_types.delete']],
            'holiday_calendar' => ['Holiday calendar', ['View' => 'holidays.view', 'Create' => 'holidays.create', 'Edit' => 'holidays.update', 'Publish' => 'holidays.publish', 'Archive' => 'holidays.delete']],
            'work_schedules_shifts' => ['Work schedules & shifts', ['View' => 'work_schedules.view', 'Create' => 'work_schedules.create', 'Edit' => 'work_schedules.update', 'Deactivate' => 'work_schedules.delete']],
            'leave_structure' => ['Leave structure', ['View' => 'leave_plans.view', 'Create' => 'leave_plans.create', 'Edit' => 'leave_plans.update', 'Publish' => 'leave_plans.publish', 'Archive' => 'leave_plans.delete']],
            'leave_policy_assignment' => ['Leave policy assignment', ['View' => 'leave_assignment.view', 'Create' => 'leave_assignment.create', 'Edit' => 'leave_assignment.update', 'Deactivate' => 'leave_assignment.delete', 'Resolve' => 'leave_assignment.update']],
            'leave_policy_publication' => ['Leave policy publication', ['View' => '', 'Approve' => ''] + $approve],
        ],
        'Entitlement & ledger' => [
            'employee_entitlement' => ['Employee entitlement', ['View' => '~my_leave.view leave_balances.view', 'Override' => 'balance_adjustments.create', 'Export' => 'leave_balances.export']],
            'leave_ledger_balance' => ['Leave ledger & balance', ['View' => '~my_leave.view leave_balances.view balance_adjustments.view', 'Adjust' => 'balance_adjustments.create', 'Approve' => 'balance_adjustments.approve', 'Reject' => '', 'Reverse' => 'balance_adjustments.create', 'Export' => 'leave_balances.export', 'Request information' => '']],
        ],
        'Leave requests' => [
            'leave_application' => ['Leave application', ['View' => '~my_leave.view leave_requests.view', 'Apply' => '~my_leave.create', 'Edit' => '~my_leave.create', 'Withdraw' => '', 'Cancel' => '', 'Approve' => 'leave_requests.approve'] + $approve],
            'team_leave_calendar' => ['Team leave calendar', ['View' => 'leave_calendar.view', 'Export' => 'leave_requests.export']],
        ],
    ],
    'Attendance Management' => [
        'Policy & integration' => [
            'attendance_policy' => ['Attendance policy', ['View' => 'attendance_policies.view', 'Create' => 'attendance_policies.create', 'Edit' => 'attendance_policies.update', 'Publish' => 'attendance_policies.publish', 'Archive' => 'attendance_policies.delete', 'Simulate' => 'attendance_policies.view']],
            'attendance_policy_assignment' => ['Attendance policy assignment', ['View' => 'attendance_assignment.view', 'Create' => 'attendance_assignment.create', 'Edit' => 'attendance_assignment.update', 'Deactivate' => 'attendance_assignment.delete', 'Resolve' => 'attendance_assignment.update']],
            'attendance_methods_locations' => ['Attendance methods & locations', ['View' => 'attendance_locations.view', 'Create' => 'attendance_locations.create', 'Edit' => 'attendance_locations.update', 'Deactivate' => 'attendance_locations.delete']],
            'physical_devices' => ['Physical devices', ['View' => 'attendance_devices.view attendance_imports.view', 'Register' => 'attendance_devices.create', 'Edit' => 'attendance_devices.update', 'Map employees' => 'attendance_devices.update', 'Sync' => 'attendance_imports.create', 'Deactivate' => 'attendance_devices.delete']],
            'attendance_policy_publication' => ['Attendance policy publication', ['View' => '', 'Approve' => ''] + $approve],
        ],
        'Daily attendance' => [
            'attendance_records' => ['Attendance records', ['View' => '~my_attendance.view attendance_records.view', 'Check in' => '~my_attendance.create', 'Check out' => '~my_attendance.create', 'Take break' => '~my_attendance.create', 'Resume work' => '~my_attendance.create', 'Edit' => '', 'Export' => 'attendance_records.export']],
            'attendance_correction' => ['Attendance correction', ['View' => '~my_attendance.view attendance_corrections.view', 'Request' => '~my_attendance.create', 'Withdraw' => '', 'Approve' => 'attendance_corrections.approve'] + $approve],
            'attendance_regularization' => ['Attendance regularization', ['View' => '~my_attendance.view wfh_requests.view', 'Request' => '~my_attendance.create', 'Approve' => 'wfh_requests.approve'] + $approve],
            'hr_attendance_dashboard' => ['HR attendance dashboard', ['View' => 'attendance_records.view', 'Export' => 'attendance_records.export']],
        ],
        'Review & closing' => [
            'violations_adjustments' => ['Violations & adjustments', ['View' => 'attendance_violations.view', 'Evaluate' => 'attendance_violations.create', 'Review' => 'attendance_violations.view', 'Approve' => '', 'Reject' => '', 'Finalize' => 'attendance_violations.approve', 'Request information' => '']],
            'monthly_attendance_closing' => ['Monthly attendance closing', ['View' => 'attendance_closing.view', 'Lock' => 'attendance_closing.update', 'Reopen' => 'attendance_closing.override', 'Approve' => ''] + $approve],
            'payroll_handoff' => ['Payroll handoff', ['View' => 'payroll_handoff.view', 'Review' => 'payroll_handoff.update', 'Approve' => '', 'Reject' => '', 'Export' => 'payroll_handoff.export', 'Request information' => '']],
            'leave_attendance_reports' => ['Leave & attendance reports', ['View' => 'attendance_reports.view', 'Export' => 'attendance_reports.export attendance_violations.export']],
        ],
    ],
    'Access & Approval' => [
        'Administration' => [
            'users' => ['Users', ['View' => 'users.view', 'Create' => 'users.update', 'Edit' => 'users.update', 'Deactivate' => 'users.update', 'Assign roles' => 'users.update', 'Reset access' => 'users.update']],
            'roles_permissions' => ['Roles & permissions', ['View' => 'roles.view', 'Create' => 'roles.create', 'Edit' => 'roles.update', 'Clone' => 'roles.create', 'Deactivate' => 'roles.delete', 'Publish' => 'roles.update']],
            'approval_workflows' => ['Approval workflows', ['View' => 'approval_rules.view', 'Create' => 'approval_rules.update', 'Edit' => 'approval_rules.update', 'Publish' => 'approval_rules.update', 'Archive' => 'approval_rules.update', 'Simulate' => 'approval_rules.view']],
            'approval_delegation' => ['Approval delegation', ['View' => 'delegations.view', 'Create' => 'delegations.create', 'Edit' => 'delegations.update', 'Revoke' => 'delegations.delete']],
            'approval_monitoring' => ['Approval monitoring', ['View' => 'approval_monitoring.view', 'Reassign' => 'approval_monitoring.reassign', 'Override' => 'approval_monitoring.override', 'Resolve' => 'approval_monitoring.reassign']],
            'audit_history' => ['Audit & history', ['View' => 'audit.view', 'Export' => 'audit.export']],
        ],
        'Personal workspace' => [
            'my_approvals' => ['My approvals', ['View' => '', 'Approve' => ''] + $approve],
            'my_requests' => ['My requests', ['View' => '', 'Submit' => '', 'Withdraw' => '', 'Resubmit' => '']],
        ],
    ],
];
