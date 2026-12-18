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

    'scopes' => [
        'own' => 'Own record',
        'team' => 'Team (reports to them)',
        'department' => 'Own department',
        'all' => 'All employees',
    ],

    'modules' => [
        'workspace' => ['label' => 'Workspace', 'branches' => [
            'profile' => ['label' => 'My profile and HR documents', 'hint' => 'Edit and submit their own profile, sign their own documents', 'actions' => ['update']],
        ]],
        'onboarding' => ['label' => 'Onboarding and profile', 'branches' => [
            'directory' => ['label' => 'Employee directory', 'hint' => 'Basic fields only: name, photo, title, department, work contact', 'actions' => ['view', 'export']],
            'employee_profiles' => ['label' => 'Employee profiles (full detail)', 'hint' => 'Sensitive data: NID or passport number and file', 'actions' => ['view', 'sensitive'], 'scoped' => true],
            'add_employee' => ['label' => 'Add employee', 'hint' => 'Create employees and invite them to the portal', 'actions' => ['create', 'invite']],
            'work_details' => ['label' => 'Edit work details', 'actions' => ['update']],
            'onboarding' => ['label' => 'Onboarding checklist', 'actions' => ['view']],
            'profile_changes' => ['label' => 'Profile correction requests', 'hint' => 'Also shows My approvals. Nobody approves their own request.', 'actions' => ['view', 'approve'], 'scoped' => true],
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
            'document_setup' => ['label' => 'Document setup', 'actions' => ['view', 'create', 'update', 'delete']],
            'document_requirements' => ['label' => 'Document requirements', 'actions' => ['view', 'update']],
            'document_types' => ['label' => 'Document category and type', 'actions' => ['view', 'create', 'update', 'delete']],
        ]],
        'admin' => ['label' => 'Reporting and admin', 'branches' => [
            'reports' => ['label' => 'Reports', 'actions' => ['view', 'export']],
            'imports' => ['label' => 'Import employees', 'actions' => ['create']],
            'company' => ['label' => 'Company settings', 'actions' => ['view', 'update']],
            'users' => ['label' => 'Users', 'hint' => 'Change role, deactivate. Only for people ranked below them.', 'actions' => ['view', 'update']],
            'roles' => ['label' => 'Roles and access', 'actions' => ['view', 'create', 'update', 'delete']],
            'audit' => ['label' => 'Audit log', 'actions' => ['view', 'export']],
            'sent_emails' => ['label' => 'Sent emails', 'hint' => 'Invite emails contain temporary passwords', 'actions' => ['view']],
        ]],
    ],

    // Only a Super Admin can grant these.
    'protected' => [
        'employee_profiles.sensitive', 'tracking.delete', 'org_structure.delete', 'grades.delete',
        'document_setup.delete', 'document_types.delete', 'roles.create', 'roles.update', 'roles.delete',
        'sent_emails.view',
    ],

    // Built-in roles. Super Admin is a system role: always everything, cannot be edited.
    'roles' => [
        'super-admin' => ['name' => 'Super Admin', 'rank' => 100],
        'admin' => ['name' => 'Admin', 'rank' => 50, 'permissions' => [
            'profile.update',
            'directory.view', 'directory.export',
            'employee_profiles.view', 'employee_profiles.sensitive',
            'add_employee.create', 'add_employee.invite', 'work_details.update', 'onboarding.view',
            'profile_changes.view', 'profile_changes.approve',
            'templates.view', 'templates.create', 'templates.update', 'assign.create',
            'tracking.view', 'tracking.update', 'tracking.export',
            'org_structure.view', 'org_structure.create', 'org_structure.update', 'org_structure.export',
            'grades.view', 'grades.create', 'grades.update',
            'role_assignments.view', 'role_assignments.update',
            'document_setup.view', 'document_setup.create', 'document_setup.update',
            'document_requirements.view', 'document_requirements.update',
            'document_types.view', 'document_types.create', 'document_types.update',
            'reports.view', 'reports.export', 'imports.create', 'company.view',
            'users.view', 'users.update', 'roles.view', 'audit.view',
        ]],
        // Approved design: a Line Manager sees their direct reports (reporting manager = them), is kept informed of
        // their team's profile changes and document status, but does not approve profile changes (HR does).
        'line-manager' => ['name' => 'Line Manager', 'rank' => 30,
            'permissions' => ['profile.update', 'directory.view', 'employee_profiles.view', 'profile_changes.view', 'tracking.view'],
            'scopes' => ['employee_profiles' => 'team', 'profile_changes' => 'team', 'tracking' => 'team']],
        'employee' => ['name' => 'Employee', 'rank' => 10, 'permissions' => ['profile.update', 'directory.view']],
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
