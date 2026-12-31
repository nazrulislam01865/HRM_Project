<?php

use App\Livewire\AccessOverview;
use App\Livewire\AccessPreview;
use App\Livewire\AccountSecurity;
use App\Livewire\ApprovalDelegations;
use App\Livewire\ApprovalMonitoring;
use App\Livewire\ApprovalRules;
use App\Livewire\Attendance;
use App\Livewire\AuditLogView;
use App\Livewire\CompanySetup;
use App\Livewire\Dashboard;
use App\Livewire\DepartmentSetup;
use App\Livewire\DocumentAssign;
use App\Livewire\DocumentLibrary;
use App\Livewire\DocumentRequirements;
use App\Livewire\DocumentRespond;
use App\Livewire\DocumentReview;
use App\Livewire\DocumentSetup;
use App\Livewire\DocumentTemplateBuilder;
use App\Livewire\DocumentTracking;
use App\Livewire\DocumentTypes;
use App\Livewire\EmployeeAccess;
use App\Livewire\EmployeeDirectory;
use App\Livewire\EmployeeForm;
use App\Livewire\Grades;
use App\Livewire\Imports;
use App\Livewire\Leave;
use App\Livewire\Login;
use App\Livewire\MasterData;
use App\Livewire\MyApprovals;
use App\Livewire\MyProfile;
use App\Livewire\MyRequests;
use App\Livewire\Notifications;
use App\Livewire\OnboardingChecklist;
use App\Livewire\ProfileChangeReview;
use App\Livewire\ProfileEdit;
use App\Livewire\ProfileView;
use App\Livewire\ReportingLines;
use App\Livewire\Reports;
use App\Livewire\RoleAssignment;
use App\Livewire\RoleManager;
use App\Livewire\RolePermissions;
use App\Livewire\SentEmails;
use App\Livewire\WorkflowEditor;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\HrDocument;
use App\Models\LeaveRequest;
use App\Services\DocumentService;
use App\Services\Leave\LeaveRequests;
use App\Support\Access;
use App\Support\BackLink;
use App\Support\NotificationLink;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Itqan\TranslationEngine\Languages;

// Per-company colours as a real stylesheet, so pages carry no inline CSS.
Route::get('/theme.css', function () {
    $company = auth()->user()?->company;
    $hex = fn ($v, $fallback) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $v) ? $v : $fallback;
    $css = ':root{--brand:'.$hex($company?->theme_primary, '#3b6fe0').';--brand-dark:'.$hex($company?->theme_accent, '#0f172a').";}\n";

    return response($css, 200, ['Content-Type' => 'text/css; charset=UTF-8', 'Cache-Control' => 'private, no-cache']);
})->name('theme');

Route::livewire('/login', Login::class)->name('login')->middleware('guest');

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->name('logout')->middleware('auth');

// English -> the page's language for every fixed text on the screens. The browser keeps it and swaps the text in
// (resources/views/partials/page-translator.blade.php), so Livewire updates and every page are translated the same way.
Route::get('/locale/dictionary', function (Request $request) {
    $dictionary = Ui::dictionary();

    return response()->json(['v' => Ui::dictionaryVersion(), 'd' => (object) $dictionary])
        ->setEtag(md5(Ui::current().Ui::dictionaryVersion()))
        ->header('Cache-Control', 'private, max-age=0, must-revalidate');
})->name('locale.dictionary');

// Language switcher: saved on the user, or in the session before sign-in. Only active languages are accepted.
Route::post('/locale', function (Request $request) {
    $code = (string) $request->input('locale');
    abort_unless(app(Languages::class)->find($code), 422);
    $request->session()->put('locale', $code);
    $request->user()?->forceFill(['locale' => $code])->save();

    return back();
})->name('locale')->middleware('throttle:30,1');

Route::middleware('auth')->group(function () {
    Route::livewire('/', Dashboard::class)->name('dashboard');
    Route::livewire('/approvals', MyApprovals::class)->name('approvals');
    Route::livewire('/notifications', Notifications::class)->name('notifications');
    // Review opens what the notification is about and only then counts it as read.
    Route::get('/notifications/{id}/open', function (string $id) {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $data = $notification->data;
        $url = ($data['subject_type'] ?? null) === 'document' && ($doc = EmployeeDocument::find($data['subject_id'] ?? 0))
            ? route('my-documents.review', $doc)
            : ($data['action_url'] ?? route('notifications'));
        // Never send someone to a page they may not open.
        if (! NotificationLink::allows(auth()->user(), $url)) {
            $notification->markAsRead();

            return redirect()->route('notifications');
        }
        // Things that need an action (sign, approve, answer) stay unread until that is done (NotificationSync).
        if (! in_array($data['subject_type'] ?? null, ['document', 'profile_change'], true) && ! ($data['declined'] ?? false)) {
            $notification->markAsRead();
        }

        return redirect(BackLink::tag($url, 'notifications'));
    })->name('notifications.open');
    Route::livewire('/account', AccountSecurity::class)->name('account');
    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::livewire('/', Attendance\Today::class)->name('today')->middleware('can:my_attendance.view');
        Route::livewire('/history', Attendance\History::class)->name('history')->middleware('can:my_attendance.view');
        Route::livewire('/work-from-home', Attendance\WorkFromHome::class)->name('wfh')->middleware('can:my_attendance.view');
        Route::livewire('/dashboard', Attendance\Records::class)->name('dashboard')->middleware('can:attendance_records.view');
        Route::livewire('/corrections', Attendance\CorrectionQueue::class)->name('corrections')->middleware('can:attendance_corrections.view');
        Route::livewire('/work-from-home/requests', Attendance\WfhQueue::class)->name('wfh-requests')->middleware('can:wfh_requests.view');
        Route::livewire('/policies', Attendance\Policies::class)->name('policies')->middleware('can:attendance_policies.view');
        Route::livewire('/assignment', Attendance\AssignmentRules::class)->name('assignment')->middleware('can:attendance_assignment.view');
        Route::livewire('/locations', Attendance\Locations::class)->name('locations')->middleware('can:attendance_locations.view');
        Route::livewire('/terminals', Attendance\Terminals::class)->name('terminals')->middleware('can:attendance_devices.view');
        Route::livewire('/terminal-ids', Attendance\TerminalIds::class)->name('terminal-ids')->middleware('can:attendance_devices.view');
        Route::livewire('/import', Attendance\ImportPunches::class)->name('import')->middleware('can:attendance_imports.view');
        Route::livewire('/violations', Attendance\Violations::class)->name('violations')->middleware('can:attendance_violations.view');
        Route::livewire('/closing', Attendance\MonthlyClosing::class)->name('closing')->middleware('can:attendance_closing.view');
        Route::livewire('/payroll', Attendance\Payroll::class)->name('payroll')->middleware('can:payroll_handoff.view');
        Route::livewire('/reports', Attendance\Reports::class)->name('reports')->middleware('can:attendance_reports.view');
    });
    Route::prefix('leave')->name('leave.')->group(function () {
        Route::livewire('/', Leave\MyLeave::class)->name('mine')->middleware('can:my_leave.view');
        Route::livewire('/requests', Leave\TeamRequests::class)->name('requests')->middleware('can:leave_requests.view');
        Route::livewire('/calendar', Leave\Calendar::class)->name('calendar')->middleware('can:leave_calendar.view');
        Route::livewire('/balances', Leave\Balances::class)->name('balances')->middleware('can:leave_balances.view');
        Route::livewire('/adjustments', Leave\Adjustments::class)->name('adjustments')->middleware('can:balance_adjustments.view');
        Route::livewire('/types', Leave\Types::class)->name('types')->middleware('can:leave_types.view');
        Route::livewire('/holidays', Leave\Holidays::class)->name('holidays')->middleware('can:holidays.view');
        Route::livewire('/schedules', Leave\Schedules::class)->name('schedules')->middleware('can:work_schedules.view');
        Route::livewire('/plans', Leave\Plans::class)->name('plans')->middleware('can:leave_plans.view');
        Route::livewire('/plan-rules', Leave\PlanRules::class)->name('plan-rules')->middleware('can:leave_plans.view');
        Route::livewire('/assignment', Leave\AssignmentRules::class)->name('assignment')->middleware('can:leave_assignment.view');
        Route::get('/requests/{leaveRequest}/file', function (LeaveRequest $leaveRequest) {
            // Evidence may be medical: only the employee, the assigned approver and HR may open it.
            abort_unless(app(LeaveRequests::class)->maySeeEvidence(auth()->user(), $leaveRequest), 403);
            abort_unless($leaveRequest->attachment_path && Storage::disk('local')->exists($leaveRequest->attachment_path), 404);

            return Storage::disk('local')->download($leaveRequest->attachment_path, $leaveRequest->attachment_name);
        })->name('file')->whereNumber('leaveRequest');
    });
    Route::livewire('/my-profile', MyProfile::class)->name('my-profile');
    Route::livewire('/my-documents/{employeeDocument}', DocumentReview::class)->name('my-documents.review')->whereNumber('employeeDocument');
    Route::get('/employee-documents/{employeeDocument}/signature', function (EmployeeDocument $employeeDocument) {
        abort_unless(Access::seesHrDocuments(auth()->user(), $employeeDocument->employee), 403);
        abort_unless($employeeDocument->signature_path && Storage::disk('local')->exists($employeeDocument->signature_path), 404);

        return Storage::disk('local')->response($employeeDocument->signature_path);
    })->name('employee-documents.signature')->whereNumber('employeeDocument');
    Route::livewire('/documents', DocumentLibrary::class)->name('documents')->middleware('can:templates.view');
    Route::livewire('/documents/templates/create', DocumentTemplateBuilder::class)->name('documents.create')->middleware('can:templates.create');
    Route::livewire('/documents/templates/{hrDocument}/edit', DocumentTemplateBuilder::class)->name('documents.edit')->whereNumber('hrDocument')->middleware('can:templates.update');
    Route::livewire('/documents/assign', DocumentAssign::class)->name('documents.assign')->middleware('can:assign.create');
    Route::livewire('/documents/tracking', DocumentTracking::class)->name('documents.tracking')->middleware('can:tracking.view');
    Route::livewire('/documents/assignments/{employeeDocument}/respond', DocumentRespond::class)->name('documents.respond')->whereNumber('employeeDocument')->middleware('can:tracking.update');
    Route::get('/employee-documents/{employeeDocument}/file', function (EmployeeDocument $employeeDocument) {
        abort_unless(Access::seesHrDocuments(auth()->user(), $employeeDocument->employee), 403);
        // Drafts, waiting and revoked documents were never sent: only HR may open them.
        abort_unless($employeeDocument->status === 'sent' || auth()->user()->can('tracking.view'), 404);
        abort_unless($employeeDocument->file_path && Storage::disk('local')->exists($employeeDocument->file_path), 404);

        return Storage::disk('local')->download($employeeDocument->file_path, $employeeDocument->file_name);
    })->name('employee-documents.file')->whereNumber('employeeDocument');
    Route::get('/employee-documents/{employeeDocument}/download', function (EmployeeDocument $employeeDocument) {
        abort_unless(Access::seesHrDocuments(auth()->user(), $employeeDocument->employee), 403);
        // Drafts, waiting and revoked documents were never sent: only HR may open them.
        abort_unless($employeeDocument->status === 'sent' || auth()->user()->can('tracking.view'), 404);
        [$bytes, $name] = app(DocumentService::class)->fileFor($employeeDocument, $employeeDocument->employee);

        return response($bytes, 200, [
            'Content-Type' => str_ends_with(strtolower($name), '.pdf') ? 'application/pdf' : 'application/octet-stream',
            'Content-Disposition' => (request()->boolean('inline') ? 'inline' : 'attachment').'; filename="'.addslashes($name).'"',
        ]);
    })->name('employee-documents.download')->whereNumber('employeeDocument');
    Route::get('/documents/{hrDocument}/file', function (HrDocument $hrDocument) {
        abort_unless($hrDocument->file_path && Storage::disk('local')->exists($hrDocument->file_path), 404);

        return Storage::disk('local')->response($hrDocument->file_path, $hrDocument->file_name);
    })->name('documents.template-file')->whereNumber('hrDocument')->middleware('can:templates.view');
    Route::livewire('/onboarding', OnboardingChecklist::class)->name('onboarding')->middleware('can:onboarding.view');
    Route::livewire('/profile-changes', ProfileChangeReview::class)->name('profile-changes')->middleware('can:profile_changes.view');
    Route::get('/employees/{employee}/id-document', function (Employee $employee) {
        abort_unless(auth()->user()->can('viewSensitive', $employee), 403);
        $profile = $employee->profile;
        abort_unless($profile?->id_document_path && Storage::disk('local')->exists($profile->id_document_path), 404);

        return Storage::disk('local')->download($profile->id_document_path, $profile->id_document_name);
    })->name('employees.id-document')->whereNumber('employee');
    // Files on an employee's profile (certificates, payslips, rÃ©sumÃ©...). Only paths the
    // profile or one of its change requests points at can be opened, and only by
    // someone allowed to see that employee.
    Route::get('/employees/{employee}/files', function (Employee $employee) {
        abort_unless(auth()->user()->can('view', $employee), 403);
        $path = (string) request()->query('path');
        // Every upload (certificates, payslips, attachments) needs "Uploaded documents"; the NID has its own permission.
        $profile = $employee->profile;
        $known = [];
        if (Access::seesFields(auth()->user(), $employee, 'documents')) {
            $known = array_diff_key($profile?->files() ?? [], [(string) $profile?->id_document_path => true]);
        }
        if ($profile?->id_document_path && auth()->user()->can('viewSensitive', $employee)) {
            $known[$profile->id_document_path] = $profile->id_document_name;
        }
        foreach ($employee->changeRequests()->get() as $request) {
            foreach ($request->changes as $change) {
                if (Access::seesChange(auth()->user(), $employee, $change['key'])) {
                    $known += EmployeeProfile::filesIn($change['payload'] ?? null);
                }
            }
        }
        abort_unless(isset($known[$path]) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $known[$path]);
    })->name('employees.file')->whereNumber('employee');
    Route::get('/employees/{employee}/photo', function (Employee $employee) {
        // Anyone signed in to the same company may see a colleague's photo (the directory shows names too).
        abort_unless($employee->photo_path && Storage::disk('local')->exists($employee->photo_path), 404);

        return Storage::disk('local')->response($employee->photo_path, null, ['Cache-Control' => 'private, max-age=3600']);
    })->name('employees.photo')->whereNumber('employee');
    Route::livewire('/employees/{employee}/edit', ProfileEdit::class)->name('employees.edit')->whereNumber('employee');
    Route::livewire('/employees', EmployeeDirectory::class)->name('employees')->middleware('can:directory.view');
    Route::livewire('/employees/create', EmployeeForm::class)->name('employees.create')->middleware('can:add_employee.create');
    Route::livewire('/employees/{employee}/work-details', EmployeeForm::class)->name('employees.work')->whereNumber('employee')->middleware('can:work_details.update');
    Route::livewire('/employees/{employee}', ProfileView::class)->name('employees.show')->whereNumber('employee');
    Route::livewire('/master-data', MasterData::class)->name('master-data')->middleware('can:org_structure.view');
    Route::livewire('/grades', Grades::class)->name('grades')->middleware('can:grades.view');
    Route::livewire('/document-types', DocumentTypes::class)->name('document-types')->middleware('can:document_types.view');
    Route::livewire('/document-setup', DocumentSetup::class)->name('document-setup')->middleware('can:document_setup.view');
    Route::livewire('/document-requirements', DocumentRequirements::class)->name('document-requirements')->middleware('can:document_requirements.view');
    Route::livewire('/role-assignments', RoleAssignment::class)->name('role-assignments')->middleware('can:role_assignments.view');
    Route::livewire('/reporting-lines', ReportingLines::class)->name('reporting-lines')->middleware('can:reporting_lines.view');
    Route::livewire('/departments', DepartmentSetup::class)->name('departments')->middleware('can:department_heads.view');
    Route::livewire('/delegations', ApprovalDelegations::class)->name('delegations');
    Route::livewire('/approval-rules', ApprovalRules::class)->name('approval-rules')->middleware('can:approval_rules.view');
    Route::livewire('/approval-rules/{process}', WorkflowEditor::class)->name('approval-rules.edit')->middleware('can:approval_rules.view');
    Route::livewire('/access-overview', AccessOverview::class)->name('access-overview')->middleware('can:roles.view');
    Route::livewire('/approval-monitoring', ApprovalMonitoring::class)->name('approval-monitoring')->middleware('can:approval_monitoring.view');
    Route::livewire('/my-requests', MyRequests::class)->name('my-requests');
    Route::livewire('/access-preview', AccessPreview::class)->name('access-preview')->middleware('can:roles.view');
    Route::livewire('/company', CompanySetup::class)->name('company')->middleware('can:company.view');
    Route::livewire('/roles', RoleManager::class)->name('roles')->middleware('can:roles.view');
    Route::livewire('/roles/{role}/permissions', RolePermissions::class)->name('roles.permissions')->whereNumber('role')->middleware('can:roles.view');
    Route::livewire('/users', EmployeeAccess::class)->name('users')->middleware('can:users.view');
    Route::livewire('/reports', Reports::class)->name('reports')->middleware('can:reports.view');
    Route::livewire('/imports', Imports::class)->name('imports')->middleware('can:imports.create');
    Route::livewire('/sent-emails', SentEmails::class)->name('sent-emails')->middleware('can:sent_emails.view');
    Route::livewire('/audit-log', AuditLogView::class)->name('audit')->middleware('can:audit.view');
});
