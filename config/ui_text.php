<?php

use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Fixed wording of the HRMS screens
|--------------------------------------------------------------------------
|
| Words written into the templates: menu items, buttons, labels. The translation
| engine translates them to Chinese (Translations > All texts, group "Page wording")
| and they are shown with @ui('group.key') or App\Support\Ui::t('group', 'English').
|
| Change or add English here; then run php artisan translation:backfill (or wait for
| the scheduler). Removing an entry stops its translation; the history is kept.
|
| Each entry: 'key' => ['English text', 'Where it is shown (for the translator and the admin list)'].
| The key is the English in snake_case, so Ui::t() finds it from the English alone.
|
*/

return [
    'nav' => [
        'leave' => ['Leave', 'Side menu item'],
        'my_leave' => ['My leave', 'Side menu item'],
        'my_requests' => ['My Requests', 'Side menu item'],
        'approval_monitoring' => ['Approval Monitoring', 'Side menu item'],
        'access_preview' => ['Access preview', 'Side menu item'],
        'team_leave_requests' => ['Team leave requests', 'Side menu item'],
        'team_leave_calendar' => ['Team leave calendar', 'Side menu item'],
        'leave_balances' => ['Leave balances', 'Side menu item'],
        'balance_adjustments' => ['Balance adjustments', 'Side menu item'],
        'setup' => ['Setup', 'Side menu item'],
        'leave_types' => ['Leave types', 'Side menu item'],
        'holiday_calendar' => ['Holiday calendar', 'Side menu item'],
        'work_schedules' => ['Work schedules', 'Side menu item'],
        'leave_plans' => ['Leave plans', 'Side menu item'],
        'plan_rules' => ['Plan rules', 'Side menu item'],
        'assignment_rules' => ['Assignment rules', 'Side menu item'],
        'attendance' => ['Attendance', 'Side menu item'],
        'check_in_and_out' => ['Check in and out', 'Side menu item'],
        'my_attendance_history' => ['My attendance history', 'Side menu item'],
        'work_from_home' => ['Work from home', 'Side menu item'],
        'attendance_dashboard' => ['Attendance dashboard', 'Side menu item'],
        'attendance_corrections' => ['Attendance corrections', 'Side menu item'],
        'work_from_home_requests' => ['Work from home requests', 'Side menu item'],
        'attendance_policies' => ['Attendance policies', 'Side menu item'],
        'attendance_assignment' => ['Attendance assignment', 'Side menu item'],
        'month_end' => ['Month end', 'Side menu item'],
        'violations_and_adjustments' => ['Violations and adjustments', 'Side menu item'],
        'monthly_closing' => ['Monthly closing', 'Side menu item'],
        'payroll_handoff' => ['Payroll handoff', 'Side menu item'],
        'leave_and_attendance_reports' => ['Leave and attendance reports', 'Side menu item'],
        'import_terminal_punches' => ['Import terminal punches', 'Side menu item'],
        'attendance_locations' => ['Attendance locations', 'Side menu item'],
        'attendance_terminals' => ['Attendance terminals', 'Side menu item'],
        'terminal_ids' => ['Terminal IDs', 'Side menu item'],
        'workspace' => ['Workspace', 'Side menu item'],
        'onboarding_profile' => ['Onboarding & Profile', 'Side menu item'],
        'master_data_setup' => ['Master Data Setup', 'Side menu item'],
        'approval_workflows' => ['Approval Workflows', 'Side menu item'],
        'reporting_admin' => ['Reporting & Admin', 'Side menu item'],
        'role_dashboard' => ['Role dashboard', 'Side menu item'],
        'my_approvals' => ['My Approvals', 'Side menu item'],
        'notifications' => ['Notifications', 'Side menu item'],
        'my_profile' => ['My profile', 'Side menu item'],
        'account_and_security' => ['Account and security', 'Side menu item'],
        'edit_my_profile' => ['Edit my profile', 'Side menu item'],
        'my_hr_documents' => ['My HR documents', 'Side menu item'],
        'my_change_requests' => ['My change requests', 'Side menu item'],
        'my_team' => ['My team', 'Side menu item'],
        'employee_directory' => ['Employee directory', 'Side menu item'],
        'add_employee' => ['Add employee', 'Side menu item'],
        'profile_correction_requests' => ['Profile correction requests', 'Side menu item'],
        'hr_document_library' => ['HR Document Library', 'Side menu item'],
        'document_templates' => ['Document templates', 'Side menu item'],
        'create_template' => ['Create Template', 'Side menu item'],
        'assign_document' => ['Assign Document', 'Side menu item'],
        'tracking' => ['Tracking', 'Side menu item'],
        'departments_positions' => ['Departments & positions', 'Side menu item'],
        'department_heads_hod' => ['Department heads (HOD)', 'Side menu item'],
        'grades_master' => ['Grades master', 'Side menu item'],
        'role_grade_reporting' => ['Role, grade & reporting', 'Side menu item'],
        'reporting_lines' => ['Reporting lines', 'Side menu item'],
        'onboarding_checklist' => ['Onboarding checklist', 'Side menu item'],
        'document_setup' => ['Document setup', 'Side menu item'],
        'document_requirements' => ['Document requirements', 'Side menu item'],
        'category_type' => ['Category / Type', 'Side menu item'],
        'approver_rules' => ['Approver rules', 'Side menu item'],
        'approval_delegation' => ['Approval delegation', 'Side menu item'],
        'sla_escalation' => ['SLA & escalation', 'Side menu item'],
        'reports' => ['Reports', 'Side menu item'],
        'import_preview_and_results' => ['Import preview and results', 'Side menu item'],
        'company_settings' => ['Company settings', 'Side menu item'],
        'user_role_assignment' => ['User role assignment', 'Side menu item'],
        'role_management' => ['Role management', 'Side menu item'],
        'access_approvals' => ['Access approvals', 'Side menu item'],
        'audit_log' => ['Audit log', 'Side menu item'],
        'sent_emails' => ['Sent emails', 'Side menu item'],
        'document' => ['Document', 'Side menu item'],
        'translations' => ['Translations', 'Side menu item'],
        'access_approval' => ['Access & Approval', 'Side menu item'],
        'overview' => ['Overview', 'Side menu item'],
        'employee_access' => ['Employee Access', 'Side menu item'],
        'roles_permissions' => ['Roles & Permissions', 'Side menu item'],
        'audit_history' => ['Audit & History', 'Side menu item'],
    ],
    'header' => [
        'welcome' => ['Welcome', "Greeting before the user's name in the top bar"],
        'notifications' => ['Notifications', 'Bell button label in the top bar'],
        'account_menu' => ['Account menu', 'Button that opens the account menu'],
        'profile' => ['Profile', 'Account menu link'],
        'change_password' => ['Change password', 'Account menu link'],
        'sign_out' => ['Sign out', 'Account menu and sidebar button'],
        'language' => ['Language', 'Language switcher label'],
        'open_menu' => ['Open menu', 'Button that opens the menu on phones'],
        'collapse_sidebar' => ['Collapse sidebar', 'Button that folds the side menu'],
        'no_role' => ['No role', 'Shown when a user has no role'],
    ],
    'progress' => [
        'onboarding_progress' => ['Onboarding progress', 'Name of the progress strip on a profile'],
        'account' => ['Account', 'Progress step: portal login activated'],
        'personal' => ['Personal', 'Progress step: personal information'],
        'education' => ['Education', 'Progress step'],
        'employment' => ['Employment', 'Progress step: employment history'],
        'documents' => ['Documents', 'Progress step'],
        'hr_docs' => ['HR docs', 'Progress step: HR documents accepted'],
        'submitted' => ['Submitted', 'Progress step: profile submitted'],
        'fixes' => ['Fixes', 'Progress step: rejected changes to fix'],
        'due' => ['Due', 'Before the profile due date'],
    ],

    // Everything else on the screens: collected by php artisan hrm:translations-scan.
    'screens' => (is_file($f = __DIR__.'/../database/translations/screens.php') ? require $f : []),

    // Wording the scan cannot see (it is built in PHP): listed with its Chinese in database/translations/zh-CN.extra.json.
    'extra' => (function () {
        $out = [];
        foreach (array_keys(json_decode(@file_get_contents(__DIR__.'/../database/translations/zh-CN.extra.json'), true) ?: []) as $english) {
            $out[Str::limit(Str::slug($english, '_'), 40, '').'_'.substr(md5($english), 0, 6)] = [$english, 'Wording built in code'];
        }

        return $out;
    })(),
];
