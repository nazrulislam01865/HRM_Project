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
    ],

    // Data access scope, narrowest first. A wider one also covers the narrower ones. To add a scope (e.g. branch),
    // put it here in order and add its query to App\Support\Access::limit().
    'scopes' => [
        'own' => 'Self only',
        'team' => 'Team / direct reports',
        'department' => 'Departmental',
        'all' => 'Global (all employees)',
    ],

    'modules' => [
        'workspace' => ['label' => 'Workspace', 'branches' => [
            'profile' => ['label' => 'My profile and HR documents', 'hint' => 'Edit and submit their own profile, sign their own documents', 'actions' => ['update']],
        ]],
        'onboarding' => ['label' => 'Onboarding and profile', 'branches' => [
            'directory' => ['label' => 'Employee directory', 'hint' => 'Basic fields only: name, photo, title, department, work contact', 'actions' => ['view', 'export']],
            'employee_profiles' => ['label' => 'Employee profiles (full detail)', 'hint' => 'Sensitive data: NID or passport number and file', 'actions' => ['view', 'sensitive'], 'scoped' => true, 'sensitive' => true],
            'add_employee' => ['label' => 'Add employee', 'hint' => 'Create employees and invite them to the portal', 'actions' => ['create', 'invite']],
            'work_details' => ['label' => 'Edit work details', 'hint' => 'Update also archives and restores employees. Delete removes an employee for good.', 'actions' => ['update', 'delete']],
            'onboarding' => ['label' => 'Onboarding checklist', 'actions' => ['view']],
            'profile_changes' => ['label' => 'Profile correction requests', 'hint' => 'Also shows My approvals. Nobody approves their own request.', 'actions' => ['view', 'approve'], 'scoped' => true],
        ]],
        'leave' => ['label' => 'Leave', 'branches' => [
            'my_leave' => ['label' => 'My leave', 'hint' => 'Own balances and requests', 'actions' => ['view', 'create']],
            'leave_requests' => ['label' => 'Team leave requests and calendar', 'hint' => 'Approve: line managers for their team, HR when a request falls back to HR', 'actions' => ['view', 'approve'], 'scoped' => true],
            'leave_balances' => ['label' => 'Leave balances and ledger', 'actions' => ['view'], 'scoped' => true],
            'balance_adjustments' => ['label' => 'Balance adjustments', 'hint' => 'HR asks, a Super Admin approves', 'actions' => ['view', 'create', 'approve'], 'scoped' => true],
            'leave_setup' => ['label' => 'Leave setup', 'hint' => 'Leave types, holidays, work schedules, leave plans and assignment rules. Holders are treated as HR approvers.', 'actions' => ['view', 'create', 'update', 'delete'], 'risk' => 'high'],
        ]],
        'documents' => ['label' => 'HR document library', 'branches' => [
            'templates' => ['label' => 'Document templates', 'hint' => 'Create, edit, publish, archive and duplicate templates', 'actions' => ['view', 'create', 'update']],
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
            'approval_rules' => ['label' => 'Approver rules', 'hint' => 'Who approves each workflow: reporting manager, department head, a role and so on', 'actions' => ['view', 'update'], 'risk' => 'high'],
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
        'document_setup.delete', 'document_types.delete', 'leave_setup.delete', 'balance_adjustments.approve', 'roles.create', 'roles.update', 'roles.delete',
        'sent_emails.view',
    ],

    /*
    | Permissions that open sensitive personal data. Each one is a switch on the Create role panel, and a role
    | without it sees the data masked. When payroll is added, its salary permission goes here too,
    | e.g. 'salary.view' => 'Salary and compensation'.
    */
    'sensitive' => [
        'employee_profiles.sensitive' => 'Identity data: NID or passport number and file',
    ],

    // Built-in roles. Super Admin is a system role: always everything, cannot be edited.
    'roles' => [
        'super-admin' => ['name' => 'Super Admin', 'code' => 'SUPER_ADMIN', 'rank' => 100, 'description' => 'Full access to everything, including access control itself. Cannot be changed.'],
        'admin' => ['name' => 'Admin', 'code' => 'ADMIN', 'rank' => 50, 'description' => 'HR administration: employees, documents and master data for the whole company.', 'permissions' => [
            'profile.update',
            'directory.view', 'directory.export',
            'employee_profiles.view', 'employee_profiles.sensitive',
            'add_employee.create', 'add_employee.invite', 'work_details.update', 'onboarding.view',
            'profile_changes.view', 'profile_changes.approve',
            'templates.view', 'templates.create', 'templates.update', 'assign.create',
            'tracking.view', 'tracking.update', 'tracking.export',
            'org_structure.view', 'org_structure.create', 'org_structure.update', 'org_structure.export',
            'grades.view', 'grades.create', 'grades.update',
            'role_assignments.view', 'role_assignments.update', 'reporting_lines.view', 'reporting_lines.update', 'delegations.view', 'delegations.create', 'delegations.update', 'sla.view', 'approval_rules.view', 'approval_rules.update',
            'document_setup.view', 'document_setup.create', 'document_setup.update',
            'document_requirements.view', 'document_requirements.update',
            'document_types.view', 'document_types.create', 'document_types.update',
            'reports.view', 'reports.export', 'imports.create', 'company.view',
            'users.view', 'users.update', 'roles.view', 'audit.view',
            'my_leave.view', 'my_leave.create', 'leave_requests.view', 'leave_requests.approve',
            'leave_balances.view', 'balance_adjustments.view', 'balance_adjustments.create',
            'leave_setup.view', 'leave_setup.create', 'leave_setup.update',
        ]],
        // Approved design: a Line Manager sees their direct reports (reporting manager = them), is kept informed of
        // their team's profile changes and document status, but does not approve profile changes (HR does).
        'line-manager' => ['name' => 'Line Manager', 'code' => 'LINE_MGR', 'rank' => 30, 'description' => 'Sees their direct reports and is kept informed of their team.',
            'permissions' => ['profile.update', 'directory.view', 'employee_profiles.view', 'profile_changes.view', 'tracking.view',
                'my_leave.view', 'my_leave.create', 'leave_requests.view', 'leave_requests.approve', 'leave_balances.view'],
            'scopes' => ['employee_profiles' => 'team', 'profile_changes' => 'team', 'tracking' => 'team', 'leave_requests' => 'team', 'leave_balances' => 'team']],
        'employee' => ['name' => 'Employee', 'code' => 'EMPLOYEE', 'rank' => 10, 'description' => 'Self-service: their own profile and HR documents.', 'permissions' => ['profile.update', 'directory.view', 'my_leave.view', 'my_leave.create']],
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
        'employees.manage' => ['directory.export', 'employee_profiles.*', 'add_employee.*', 'work_details.*', 'onboarding.*', 'role_assignments.*'],
        'profile.self' => ['profile.update'],
        'profile-changes.review' => ['profile_changes.*'],
        'documents.manage' => ['templates.*', 'assign.*', 'tracking.*'],
        'reports.view' => ['reports.*'],
        'imports.manage' => ['imports.*'],
        'audit.view' => ['audit.*'],
    ],
];
