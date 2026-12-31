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
        'archive' => 'Archive',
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

    // Data scopes, narrowest first (App\Support\Access::within() finds the people of each one).
    'scopes' => [
        'own' => 'Self only',
        'direct' => 'Direct reports',
        'reports' => 'All reports',
        'department' => 'Department',
        'branch' => 'Branch',
        'departments' => 'Selected departments',
        'branches' => 'Selected branches',
        'custom' => 'Custom scope',
        'all' => 'Company-wide',
    ],

    'scope_guide' => [
        'own' => ['Only the employee’s own record, leave or attendance.', 'An employee sees their own attendance, not a colleague’s.'],
        'direct' => ['Only employees whose reporting manager is this user.', 'A manager sees the people who report directly to them.'],
        'reports' => ['All direct and indirect reports in the reporting hierarchy.', 'A manager reaches everyone anywhere underneath their reporting line.'],
        'department' => ['Only employees in the user’s own department.', 'The head of Operations sees all Operations employees.'],
        'branch' => ['Only employees in the user’s own office.', 'Records of one office only.'],
        'departments' => ['Records in the selected departments only.', 'HR can manage Finance and Operations even when they belong to Human Resources.'],
        'branches' => ['Records in the selected offices only.', 'Access to the chosen office locations.'],
        'custom' => ['Only the departments, offices or employees that are picked.', 'Access to Finance and one other office.'],
        'all' => ['All employee records in the company.', 'HR sees the permitted records of all offices.'],
    ],

    // Information inside a profile. A person needs the field here AND "View" (or "Edit") of one of the items, in the same role.
    'fields' => [
        'basic' => ['label' => 'Basic profile', 'example' => 'Name, employee ID, photo', 'items' => ['employee_directory', 'personal_information']],
        'contact' => ['label' => 'Personal contact information', 'example' => 'Personal phone, email, home address', 'items' => ['personal_information']],
        'employment' => ['label' => 'Employment information', 'example' => 'Job title, joining date, reporting manager', 'items' => ['employment_information']],
        'salary' => ['label' => 'Salary & compensation', 'example' => 'Base pay, allowances, bonus', 'items' => ['employment_information']],
        'bank' => ['label' => 'Bank details', 'example' => 'Account number, bank name', 'items' => ['personal_information']],
        'identity' => ['label' => 'National ID / passport', 'example' => 'Identity number and passport number', 'items' => ['personal_information', 'employee_uploads']],
        'medical' => ['label' => 'Medical information', 'example' => 'Health declaration, medical evidence', 'items' => ['personal_information']],
        'emergency' => ['label' => 'Emergency contact', 'example' => 'Contact name, relationship, phone', 'items' => ['personal_information']],
        'signed_docs' => ['label' => 'Signed HR documents', 'example' => 'Signed offer letter or contract', 'items' => ['my_hr_documents', 'hr_document_assignment'], 'read_only' => true],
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
            'work_details' => ['label' => 'Edit work details', 'hint' => 'Archive also restores employees. Delete removes an employee for good.', 'actions' => ['update', 'archive', 'delete']],
            'onboarding' => ['label' => 'Onboarding checklist', 'actions' => ['view']],
            'profile_changes' => ['label' => 'Profile correction requests', 'hint' => 'Also shows My approvals. Nobody approves their own request.', 'actions' => ['view', 'approve'], 'scoped' => true],
        ]],
        'leave' => ['label' => 'Leave', 'branches' => [
            'my_leave' => ['label' => 'My leave', 'hint' => 'Own balances and requests', 'actions' => ['view', 'create']],
            'leave_requests' => ['label' => 'Team leave requests and calendar', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve', 'export'], 'scoped' => true],
            'leave_balances' => ['label' => 'Leave balances and ledger', 'actions' => ['view', 'export'], 'scoped' => true],
            'balance_adjustments' => ['label' => 'Balance adjustments', 'hint' => 'Whoever asks never approves: another HR approver does, or a Super Admin', 'actions' => ['view', 'create', 'approve'], 'scoped' => true],
            'leave_calendar' => ['label' => 'Team leave calendar', 'actions' => ['view'], 'scoped' => true],
            'leave_types' => ['label' => 'Leave types', 'actions' => ['view', 'create', 'update', 'delete']],
            'holidays' => ['label' => 'Holiday calendar', 'actions' => ['view', 'create', 'update', 'delete', 'publish']],
            'work_schedules' => ['label' => 'Work schedules', 'actions' => ['view', 'create', 'update', 'delete']],
            'leave_plans' => ['label' => 'Leave plans and plan rules', 'actions' => ['view', 'create', 'update', 'delete', 'publish']],
            'leave_assignment' => ['label' => 'Leave assignment rules', 'actions' => ['view', 'create', 'update', 'delete']],
        ]],
        'attendance' => ['label' => 'Attendance', 'branches' => [
            'my_attendance' => ['label' => 'My attendance', 'hint' => 'Check in and out, own history, corrections and work from home', 'actions' => ['view', 'create']],
            'attendance_records' => ['label' => 'Attendance dashboard and records', 'actions' => ['view', 'export'], 'scoped' => true],
            'attendance_corrections' => ['label' => 'Attendance corrections', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve'], 'scoped' => true],
            'wfh_requests' => ['label' => 'Work from home requests', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve'], 'scoped' => true],
            'attendance_violations' => ['label' => 'Violations and adjustments', 'hint' => 'Create: run the attendance rules, which only propose. Approve: post, reject or take back a penalty, never their own.', 'actions' => ['view', 'create', 'approve', 'export'], 'scoped' => true, 'risk' => 'high'],
            'attendance_closing' => ['label' => 'Monthly closing', 'hint' => 'Update: close a month. Override: reopen a closed month, with a reason.', 'actions' => ['view', 'update', 'override'], 'risk' => 'high'],
            'payroll_handoff' => ['label' => 'Payroll handoff', 'hint' => 'Adjustment days of a closed month for payroll. Days, not money.', 'actions' => ['view', 'update', 'export'], 'risk' => 'high'],
            'attendance_imports' => ['label' => 'Import terminal punches', 'hint' => 'CSV files from attendance terminals', 'actions' => ['view', 'create'], 'risk' => 'high'],
            'attendance_reports' => ['label' => 'Leave and attendance reports', 'actions' => ['view', 'export'], 'scoped' => true],
            'attendance_policies' => ['label' => 'Attendance policies', 'actions' => ['view', 'create', 'update', 'delete', 'publish']],
            'attendance_assignment' => ['label' => 'Attendance assignment', 'actions' => ['view', 'create', 'update', 'delete']],
            'attendance_locations' => ['label' => 'Attendance locations', 'actions' => ['view', 'create', 'update', 'delete']],
            'attendance_devices' => ['label' => 'Attendance terminals and terminal IDs', 'actions' => ['view', 'create', 'update', 'delete']],
        ]],
        'documents' => ['label' => 'HR document library', 'branches' => [
            'templates' => ['label' => 'Document templates', 'hint' => 'Create, edit, archive and duplicate templates. Publish makes a template available to send.', 'actions' => ['view', 'create', 'update', 'publish']],
            'assign' => ['label' => 'Assign document', 'actions' => ['create']],
            'tracking' => ['label' => 'Tracking', 'hint' => 'Update: remind, extend, revoke, answer. Delete: drafts.', 'actions' => ['view', 'update', 'delete', 'export'], 'scoped' => true],
        ]],
        'master' => ['label' => 'Master data setup', 'branches' => [
            'org_structure' => ['label' => 'Departments and positions', 'actions' => ['view', 'create', 'update', 'delete', 'export']],
            'department_heads' => ['label' => 'Department heads', 'actions' => ['view', 'update']],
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
        'document_setup.delete', 'document_types.delete', 'balance_adjustments.approve', 'roles.create', 'roles.update', 'roles.delete',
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

    // Built-in roles. What each one may do is worked out by App\Support\Access::defaultGrants().
    'roles' => [
        'super-admin' => ['name' => 'Super Administrator', 'code' => 'SUPER_ADMIN', 'rank' => 100, 'description' => 'Built-in system role. Full access, not configurable.'],
        'admin' => ['name' => 'HR Administrator', 'code' => 'ADMIN', 'rank' => 50, 'description' => 'HR configuration and operational approvals'],
        'hr-executive' => ['name' => 'HR Executive', 'code' => 'HR_EXEC', 'rank' => 40, 'description' => 'Daily HR operations'],
        'department-manager' => ['name' => 'Department Manager', 'code' => 'DEPT_MGR', 'rank' => 35, 'description' => 'Department-level approvals and visibility'],
        'line-manager' => ['name' => 'Line Manager', 'code' => 'LINE_MGR', 'rank' => 30, 'description' => 'Direct-report approvals'],
        'employee' => ['name' => 'Employee', 'code' => 'EMPLOYEE', 'rank' => 10, 'description' => 'Employee self-service'],
        'auditor' => ['name' => 'Auditor', 'code' => 'AUDITOR', 'rank' => 20, 'description' => 'Read-only operational audit'],
    ],

    // Ready-made starting points offered when a Super Admin creates a new role.
    // (Line Manager used to be offered here; it is now a built-in role.)
    'presets' => [],

    // Old flat keys (before the access tree) and what each one became.
    'legacy' => [
        // The setup branches used to be one permission for all of their pages.
        'leave_setup.view' => ['leave_types.view', 'holidays.view', 'work_schedules.view', 'leave_plans.view', 'leave_assignment.view'],
        'leave_setup.create' => ['leave_types.create', 'holidays.create', 'work_schedules.create', 'leave_plans.create', 'leave_assignment.create'],
        'leave_setup.update' => ['leave_types.update', 'holidays.update', 'work_schedules.update', 'leave_plans.update', 'leave_assignment.update'],
        'leave_setup.delete' => ['leave_types.delete', 'holidays.delete', 'work_schedules.delete', 'leave_plans.delete', 'leave_assignment.delete'],
        'leave_setup.publish' => ['holidays.publish', 'leave_plans.publish'],
        'attendance_setup.view' => ['attendance_policies.view', 'attendance_assignment.view', 'attendance_locations.view', 'attendance_devices.view'],
        'attendance_setup.create' => ['attendance_policies.create', 'attendance_assignment.create', 'attendance_locations.create', 'attendance_devices.create'],
        'attendance_setup.update' => ['attendance_policies.update', 'attendance_assignment.update', 'attendance_locations.update', 'attendance_devices.update'],
        'attendance_setup.delete' => ['attendance_policies.delete', 'attendance_assignment.delete', 'attendance_locations.delete', 'attendance_devices.delete'],
        'attendance_setup.publish' => ['attendance_policies.publish'],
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
