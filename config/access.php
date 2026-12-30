<?php

/*
| Role-based access tree: module -> branch (one sidebar menu) -> actions.
| A permission key is "<branch>.<action>", e.g. "add_employee.create".
|
| - 'scoped' branches hold people records; a role also sets how far it reaches
|   (own, team, department, all). Configuration branches always reach everything.
| - 'protected' actions can only be granted by a Super Admin (deletes, sensitive data,
|   access control itself). They are drawn red in the matrix.
| - Any action other than "view" also turns "view" on for that branch.
| - 'risk' => 'high' and 'sensitive' => true only label a branch in the permission matrix.
| - A new module is added here; the matrix, scopes, role panels and approval rules pick it up from this file.
*/

return [
    'actions' => [
        'view' => 'View',
        'create' => 'Create',
        'update' => 'Update',
        'delete' => 'Delete',
        'export' => 'Export',
        'approve' => 'Approve',
        'invite' => 'Invite',
        'sensitive' => 'Sensitive data',
        'publish' => 'Publish',
        'reassign' => 'Reassign',
        'override' => 'Override',
        // Field groups of an employee's profile (branch "field_access").
        'contact' => 'Personal contact and address',
        'employment' => 'Employment and background',
        'emergency' => 'Emergency contact',
        'documents' => 'Uploaded documents',
        'signed_docs' => 'Signed HR documents',
        'medical' => 'Medical evidence',
    ],

    // Data access scope, narrowest first. With several roles, each role adds its own reach (App\Support\Access::limit()).
    // 'branch' = same office (country and city). 'custom' = departments, offices and people picked on the role.
    'scopes' => [
        'own' => 'Self only',
        'team' => 'Team / direct reports',
        'department' => 'Departmental',
        'branch' => 'Branch (same office)',
        'custom' => 'Custom selection',
        'all' => 'Global (all employees)',
    ],

    'modules' => [
        'workspace' => ['label' => 'Workspace', 'branches' => [
            'profile' => ['label' => 'My profile and HR documents', 'hint' => 'Edit and submit their own profile, sign their own documents', 'actions' => ['update']],
        ]],
        'onboarding' => ['label' => 'Onboarding and profile', 'branches' => [
            'directory' => ['label' => 'Employee directory', 'hint' => 'Basic fields only: name, photo, title, department, work contact', 'actions' => ['view', 'export']],
            'employee_profiles' => ['label' => 'Employee profiles (full detail)', 'hint' => 'Sensitive data: NID or passport number and file', 'actions' => ['view', 'sensitive'], 'scoped' => true, 'sensitive' => true],
            'field_access' => ['label' => 'Field access on employee profiles', 'hint' => 'Which groups of fields are shown. Reach is the one set for employee profiles. A group that is off is hidden.', 'actions' => ['contact', 'employment', 'emergency', 'documents', 'signed_docs', 'medical'], 'sensitive' => true],
            'add_employee' => ['label' => 'Add employee', 'hint' => 'Create employees and invite them to the portal', 'actions' => ['create', 'invite']],
            'work_details' => ['label' => 'Edit work details', 'hint' => 'Update also archives and restores employees. Delete removes an employee for good.', 'actions' => ['update', 'delete']],
            'onboarding' => ['label' => 'Onboarding checklist', 'actions' => ['view']],
            'profile_changes' => ['label' => 'Profile correction requests', 'hint' => 'Also shows My approvals. Nobody approves their own request.', 'actions' => ['view', 'approve'], 'scoped' => true],
        ]],
        'leave' => ['label' => 'Leave', 'branches' => [
            'my_leave' => ['label' => 'My leave', 'hint' => 'Own balances and requests', 'actions' => ['view', 'create']],
            'leave_requests' => ['label' => 'Team leave requests and calendar', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve', 'export'], 'scoped' => true],
            'leave_balances' => ['label' => 'Leave balances and ledger', 'actions' => ['view', 'export'], 'scoped' => true],
            'balance_adjustments' => ['label' => 'Balance adjustments', 'hint' => 'Whoever asks never approves: another HR approver does, or a Super Admin', 'actions' => ['view', 'create', 'approve'], 'scoped' => true],
            'leave_setup' => ['label' => 'Leave setup', 'hint' => 'Leave types, holidays, work schedules, leave plans and assignment rules. Publish: make a holiday or plan live.', 'actions' => ['view', 'create', 'update', 'delete', 'publish'], 'risk' => 'high'],
        ]],
        'attendance' => ['label' => 'Attendance', 'branches' => [
            'my_attendance' => ['label' => 'My attendance', 'hint' => 'Check in and out, own history, corrections and work from home', 'actions' => ['view', 'create']],
            'attendance_records' => ['label' => 'Attendance dashboard and records', 'actions' => ['view', 'export'], 'scoped' => true],
            'attendance_corrections' => ['label' => 'Attendance corrections', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve'], 'scoped' => true],
            'wfh_requests' => ['label' => 'Work from home requests', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve'], 'scoped' => true],
            'attendance_violations' => ['label' => 'Violations and adjustments', 'hint' => 'Create: run the attendance rules, which only propose. Approve: post, reject or take back a penalty, never their own.', 'actions' => ['view', 'create', 'approve', 'export'], 'scoped' => true, 'risk' => 'high'],
            'attendance_closing' => ['label' => 'Monthly closing', 'hint' => 'Update: close a month. Override: reopen a closed month, with a reason.', 'actions' => ['view', 'update', 'override'], 'risk' => 'high'],
            'payroll_handoff' => ['label' => 'Payroll handoff', 'hint' => 'Adjustment days of a closed month for payroll. Days, not money.', 'actions' => ['view', 'export'], 'risk' => 'high'],
            'attendance_imports' => ['label' => 'Import terminal punches', 'hint' => 'CSV files from attendance terminals', 'actions' => ['view', 'create'], 'risk' => 'high'],
            'attendance_setup' => ['label' => 'Attendance setup', 'hint' => 'Attendance policies, locations, terminals and who gets them. Publish: make one of them live.', 'actions' => ['view', 'create', 'update', 'delete', 'publish'], 'risk' => 'high'],
        ]],
        'documents' => ['label' => 'HR document library', 'branches' => [
            'templates' => ['label' => 'Document templates', 'hint' => 'Create, edit, archive and duplicate templates. Publish makes a template available to send.', 'actions' => ['view', 'create', 'update', 'publish']],
            'assign' => ['label' => 'Assign document', 'actions' => ['create']],
            'tracking' => ['label' => 'Tracking', 'hint' => 'Update: remind, extend, revoke, answer. Delete: drafts.', 'actions' => ['view', 'update', 'delete', 'export'], 'scoped' => true],
        ]],
        'master' => ['label' => 'Master data setup', 'branches' => [
            'org_structure' => ['label' => 'Departments and positions', 'actions' => ['view', 'create', 'update', 'delete', 'export']],
            'grades' => ['label' => 'Grades master', 'actions' => ['view', 'create', 'update', 'delete']],
            'role_assignments' => ['label' => 'Role, grade and reporting', 'actions' => ['view', 'update']],
            'reporting_lines' => ['label' => 'Reporting line setup', 'hint' => 'Line manager, dotted-line manager and fallback approver', 'actions' => ['view', 'update', 'export']],
            'document_setup' => ['label' => 'Document setup', 'actions' => ['view', 'create', 'update', 'delete']],
            'document_requirements' => ['label' => 'Document requirements', 'actions' => ['view', 'update']],
            'document_types' => ['label' => 'Document category and type', 'actions' => ['view', 'create', 'update', 'delete']],
        ]],
        'workflows' => ['label' => 'Approval workflows', 'branches' => [
            'delegations' => ['label' => 'Approval delegation', 'hint' => 'Who covers for an approver while they are away', 'actions' => ['view', 'create', 'update', 'delete']],
            'approval_monitoring' => ['label' => 'Approval monitoring', 'hint' => 'Every waiting request. Reassign: give it to someone else. Override: decide it with a reason, never your own.', 'actions' => ['view', 'reassign', 'override'], 'risk' => 'high'],
            'approval_rules' => ['label' => 'Approval workflows', 'hint' => 'The steps of each workflow: reporting manager, department head, a role and so on', 'actions' => ['view', 'update'], 'risk' => 'high'],
            'sla' => ['label' => 'SLA and auto-escalation', 'hint' => 'Deadlines, reminders and where overdue approvals go', 'actions' => ['view', 'create', 'update'], 'risk' => 'high'],
        ]],
        'admin' => ['label' => 'Reporting and admin', 'branches' => [
            'reports' => ['label' => 'Reports', 'actions' => ['view', 'export']],
            'imports' => ['label' => 'Import employees', 'actions' => ['create'], 'risk' => 'high'],
            'company' => ['label' => 'Company settings', 'actions' => ['view', 'update']],
            'users' => ['label' => 'User role assignment', 'hint' => 'Request roles for people ranked below them, deactivate accounts. A Super Admin approves every role change.', 'actions' => ['view', 'update'], 'risk' => 'high'],
            'roles' => ['label' => 'Role management and permissions', 'actions' => ['view', 'create', 'update', 'delete'], 'risk' => 'high'],
            'audit' => ['label' => 'Audit log', 'actions' => ['view', 'export']],
            'sent_emails' => ['label' => 'Sent emails', 'hint' => 'Invite emails contain temporary passwords', 'actions' => ['view'], 'sensitive' => true],
            'translations' => ['label' => 'Translations', 'hint' => 'Review and edit the Chinese wording of the screens, and the AI translator settings', 'actions' => ['update'], 'risk' => 'high'],
        ]],
    ],

    // Only a Super Admin can grant these.
    'protected' => [
        'employee_profiles.sensitive', 'work_details.delete', 'tracking.delete', 'org_structure.delete', 'grades.delete',
        'document_setup.delete', 'document_types.delete', 'leave_setup.delete', 'attendance_setup.delete', 'balance_adjustments.approve', 'roles.create', 'roles.update', 'roles.delete',
        'sent_emails.view', 'field_access.medical',
    ],

    /*
    | Permissions that open sensitive personal data. Each one is a switch on the Create role panel, and a role
    | without it sees the data masked. When payroll is added, its salary permission goes here too,
    | e.g. 'salary.view' => 'Salary and compensation'.
    */
    'sensitive' => [
        'employee_profiles.sensitive' => 'Identity data: NID or passport number and file',
        'field_access.medical' => 'Medical evidence attached to leave requests',
    ],

    // Built-in roles. Super Admin is a system role: always everything, cannot be edited.
    'roles' => [
        'super-admin' => ['name' => 'Super Admin', 'code' => 'SUPER_ADMIN', 'rank' => 100, 'description' => 'Full access to everything, including access control itself. Cannot be changed.'],
        'admin' => ['name' => 'HR Administrator', 'code' => 'ADMIN', 'rank' => 50, 'description' => 'HR administration for the whole company: employees, documents, leave and approvals. Users, roles and workflows belong to the Super Admin.', 'permissions' => [
            'profile.update',
            'directory.view', 'directory.export',
            'employee_profiles.view', 'employee_profiles.sensitive', 'field_access.*',
            'add_employee.create', 'add_employee.invite', 'work_details.update', 'onboarding.view',
            'profile_changes.view', 'profile_changes.approve',
            'templates.view', 'templates.create', 'templates.update', 'templates.publish', 'assign.create',
            'tracking.view', 'tracking.update', 'tracking.export',
            'org_structure.view', 'org_structure.create', 'org_structure.update', 'org_structure.export',
            'grades.view', 'grades.create', 'grades.update',
            'role_assignments.view', 'role_assignments.update', 'reporting_lines.view', 'reporting_lines.update', 'delegations.view', 'delegations.create', 'delegations.update', 'sla.view', 'approval_monitoring.*',
            'document_setup.view', 'document_setup.create', 'document_setup.update',
            'document_requirements.view', 'document_requirements.update',
            'document_types.view', 'document_types.create', 'document_types.update',
            'reports.view', 'reports.export', 'imports.create', 'company.view',
            'audit.view', 'audit.export',
            'my_leave.view', 'my_leave.create', 'leave_requests.view', 'leave_requests.approve', 'leave_requests.export',
            'leave_balances.view', 'leave_balances.export', 'balance_adjustments.view', 'balance_adjustments.create', 'balance_adjustments.approve',
            'leave_setup.view', 'leave_setup.create', 'leave_setup.update', 'leave_setup.publish',
            'my_attendance.view', 'my_attendance.create', 'attendance_records.view', 'attendance_records.export',
            'attendance_corrections.view', 'attendance_corrections.approve', 'wfh_requests.view', 'wfh_requests.approve',
            'attendance_setup.view', 'attendance_setup.create', 'attendance_setup.update', 'attendance_setup.publish',
            'attendance_violations.view', 'attendance_violations.create', 'attendance_violations.approve', 'attendance_violations.export',
            'attendance_closing.view', 'attendance_closing.update', 'attendance_closing.override', 'payroll_handoff.view', 'payroll_handoff.export', 'attendance_imports.view', 'attendance_imports.create',
        ]],
        // Prepares and updates; never publishes, approves, deletes or sees identity, emergency or medical data.
        'hr-executive' => ['name' => 'HR Executive', 'code' => 'HR_EXEC', 'rank' => 40, 'description' => 'Day-to-day HR work for the whole company. Prepares records; an HR Administrator publishes and approves.', 'permissions' => [
            'profile.update', 'directory.view',
            'employee_profiles.view', 'field_access.contact', 'field_access.employment',
            'add_employee.create', 'add_employee.invite', 'work_details.update', 'onboarding.view', 'profile_changes.view',
            'templates.view', 'templates.create', 'templates.update', 'assign.create', 'tracking.view', 'tracking.update',
            'org_structure.view', 'grades.view', 'role_assignments.view', 'reporting_lines.view',
            'document_setup.view', 'document_requirements.view', 'document_types.view', 'reports.view',
            'my_leave.view', 'my_leave.create', 'leave_requests.view', 'leave_balances.view',
            'balance_adjustments.view', 'balance_adjustments.create',
            'leave_setup.view', 'leave_setup.create', 'leave_setup.update',
            'my_attendance.view', 'my_attendance.create', 'attendance_records.view', 'attendance_corrections.view', 'wfh_requests.view',
            'attendance_setup.view', 'attendance_setup.create', 'attendance_setup.update',
            'attendance_violations.view', 'attendance_violations.create', 'attendance_closing.view', 'payroll_handoff.view', 'attendance_imports.view', 'attendance_imports.create',
        ]],
        // The same work as a Line Manager, for the whole department.
        'department-manager' => ['name' => 'Department Manager', 'code' => 'DEPT_MGR', 'rank' => 35, 'description' => 'Sees and decides leave for their department. Their own requests go to a Super Admin.',
            'permissions' => ['profile.update', 'directory.view', 'employee_profiles.view', 'field_access.contact', 'field_access.employment', 'field_access.emergency',
                'profile_changes.view', 'tracking.view', 'my_leave.view', 'my_leave.create', 'leave_requests.view', 'leave_requests.approve', 'leave_balances.view',
                'my_attendance.view', 'my_attendance.create', 'attendance_records.view', 'attendance_corrections.view', 'attendance_corrections.approve', 'wfh_requests.view', 'wfh_requests.approve'],
            'scopes' => ['employee_profiles' => 'department', 'profile_changes' => 'department', 'tracking' => 'department', 'leave_requests' => 'department', 'leave_balances' => 'department',
                'attendance_records' => 'department', 'attendance_corrections' => 'department', 'wfh_requests' => 'department']],
        // Approved design: a Line Manager sees their direct reports (reporting manager = them), is kept informed of
        // their team's profile changes and document status, but does not approve profile changes (HR does).
        'line-manager' => ['name' => 'Line Manager', 'code' => 'LINE_MGR', 'rank' => 30, 'description' => 'Sees their direct reports and is kept informed of their team.',
            'permissions' => ['profile.update', 'directory.view', 'employee_profiles.view', 'field_access.contact', 'field_access.employment', 'field_access.emergency', 'profile_changes.view', 'tracking.view',
                'my_leave.view', 'my_leave.create', 'leave_requests.view', 'leave_requests.approve', 'leave_balances.view',
                'my_attendance.view', 'my_attendance.create', 'attendance_records.view', 'attendance_corrections.view', 'attendance_corrections.approve', 'wfh_requests.view', 'wfh_requests.approve'],
            'scopes' => ['employee_profiles' => 'team', 'profile_changes' => 'team', 'tracking' => 'team', 'leave_requests' => 'team', 'leave_balances' => 'team',
                'attendance_records' => 'team', 'attendance_corrections' => 'team', 'wfh_requests' => 'team']],
        // Looks, never changes anything. Sent emails stay closed: they hold temporary passwords.
        'auditor' => ['name' => 'Auditor', 'code' => 'AUDITOR', 'rank' => 20, 'description' => 'Reads records, access settings, workflows and the audit log. Changes nothing.', 'permissions' => [
            'profile.update', 'my_leave.view', 'my_leave.create', 'directory.view', 'employee_profiles.view', 'field_access.employment', 'onboarding.view', 'profile_changes.view',
            'leave_requests.view', 'leave_balances.view', 'balance_adjustments.view', 'leave_setup.view', 'templates.view', 'tracking.view',
            'my_attendance.view', 'my_attendance.create', 'attendance_records.view', 'attendance_corrections.view', 'wfh_requests.view', 'attendance_setup.view', 'attendance_violations.view', 'attendance_closing.view', 'payroll_handoff.view', 'attendance_imports.view',
            'org_structure.view', 'grades.view', 'role_assignments.view', 'reporting_lines.view', 'document_setup.view', 'document_requirements.view', 'document_types.view',
            'delegations.view', 'approval_monitoring.view', 'approval_rules.view', 'sla.view', 'reports.view', 'company.view', 'users.view', 'roles.view', 'audit.view',
        ]],
        'employee' => ['name' => 'Employee', 'code' => 'EMPLOYEE', 'rank' => 10, 'description' => 'Self-service: their own profile and HR documents.', 'permissions' => ['profile.update', 'directory.view', 'my_leave.view', 'my_leave.create', 'my_attendance.view', 'my_attendance.create']],
    ],

    // Ready-made starting points offered when a Super Admin creates a new role.
    // (Line Manager used to be offered here; it is now a built-in role.)
    'presets' => [],

    // Old flat keys (before the access tree) and what each one became.
    'legacy' => [
        'master-data.manage' => ['org_structure.*', 'grades.*', 'document_setup.*', 'document_requirements.*', 'document_types.*'],
        'company.manage' => ['company.*'],
        'roles.manage' => ['roles.*'],
        'users.manage' => ['users.*'],
        'employees.view' => ['directory.view'],
        'employees.manage' => ['directory.export', 'employee_profiles.*', 'field_access.*', 'add_employee.*', 'work_details.*', 'onboarding.*', 'role_assignments.*'],
        'profile.self' => ['profile.update'],
        'profile-changes.review' => ['profile_changes.*'],
        'documents.manage' => ['templates.*', 'assign.*', 'tracking.*'],
        'reports.view' => ['reports.*'],
        'imports.manage' => ['imports.*'],
        'audit.view' => ['audit.*'],
    ],
];
