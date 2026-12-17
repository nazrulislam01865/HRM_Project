<?php

use App\Livewire\AccountSecurity;
use App\Livewire\CompanySetup;
use App\Livewire\MyApprovals;
use App\Livewire\OnboardingChecklist;
use App\Livewire\ProfileChangeReview;
use App\Livewire\ProfileEdit;
use App\Livewire\ProfileView;
use App\Livewire\DocumentLibrary;
use App\Livewire\MyProfile;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Support\Facades\Storage;
use App\Livewire\Notifications;
use App\Livewire\Dashboard;
use App\Livewire\EmployeeDirectory;
use App\Livewire\EmployeeForm;
use App\Livewire\Login;
use App\Livewire\MasterData;
use App\Livewire\RoleManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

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

Route::middleware('auth')->group(function () {
    Route::livewire('/', Dashboard::class)->name('dashboard');
    Route::livewire('/approvals', MyApprovals::class)->name('approvals')->middleware('can:profile-changes.review');
    Route::livewire('/notifications', Notifications::class)->name('notifications');
    // Review opens what the notification is about and only then counts it as read.
    Route::get('/notifications/{id}/open', function (string $id) {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $data = $notification->data;
        $url = ($data['subject_type'] ?? null) === 'document' && ($doc = EmployeeDocument::find($data['subject_id'] ?? 0))
            ? route('my-documents.review', $doc)
            : ($data['action_url'] ?? route('notifications'));
        // Things that need an action (sign, approve, answer) stay unread until that is done (NotificationSync).
        if (! in_array($data['subject_type'] ?? null, ['document', 'profile_change'], true) && ! ($data['declined'] ?? false)) {
            $notification->markAsRead();
        }

        return redirect(\App\Support\BackLink::tag($url, 'notifications'));
    })->name('notifications.open');
    Route::livewire('/account', AccountSecurity::class)->name('account');
    Route::livewire('/my-profile', MyProfile::class)->name('my-profile');
    Route::livewire('/my-documents/{employeeDocument}', \App\Livewire\DocumentReview::class)->name('my-documents.review')->whereNumber('employeeDocument');
    Route::get('/employee-documents/{employeeDocument}/signature', function (EmployeeDocument $employeeDocument) {
        abort_unless(auth()->user()->can('view', $employeeDocument->employee) || auth()->user()->can('documents.manage'), 403);
        abort_unless($employeeDocument->signature_path && Storage::disk('local')->exists($employeeDocument->signature_path), 404);

        return Storage::disk('local')->response($employeeDocument->signature_path);
    })->name('employee-documents.signature')->whereNumber('employeeDocument');
    Route::middleware('can:documents.manage')->group(function () {
        Route::livewire('/documents', DocumentLibrary::class)->name('documents');
        Route::livewire('/documents/templates/create', \App\Livewire\DocumentTemplateBuilder::class)->name('documents.create');
        Route::livewire('/documents/templates/{hrDocument}/edit', \App\Livewire\DocumentTemplateBuilder::class)->name('documents.edit')->whereNumber('hrDocument');
        Route::livewire('/documents/assign', \App\Livewire\DocumentAssign::class)->name('documents.assign');
        Route::livewire('/documents/tracking', \App\Livewire\DocumentTracking::class)->name('documents.tracking');
        Route::livewire('/documents/assignments/{employeeDocument}/respond', \App\Livewire\DocumentRespond::class)->name('documents.respond')->whereNumber('employeeDocument');
    });
    Route::get('/employee-documents/{employeeDocument}/file', function (EmployeeDocument $employeeDocument) {
        abort_unless(auth()->user()->can('view', $employeeDocument->employee), 403);
        // Drafts, waiting and revoked documents were never sent: only HR may open them.
        abort_unless($employeeDocument->status === 'sent' || auth()->user()->can('documents.manage'), 404);
        abort_unless($employeeDocument->file_path && Storage::disk('local')->exists($employeeDocument->file_path), 404);

        return Storage::disk('local')->download($employeeDocument->file_path, $employeeDocument->file_name);
    })->name('employee-documents.file')->whereNumber('employeeDocument');
    Route::get('/employee-documents/{employeeDocument}/download', function (EmployeeDocument $employeeDocument) {
        abort_unless(auth()->user()->can('view', $employeeDocument->employee) || auth()->user()->can('documents.manage'), 403);
        // Drafts, waiting and revoked documents were never sent: only HR may open them.
        abort_unless($employeeDocument->status === 'sent' || auth()->user()->can('documents.manage'), 404);
        [$bytes, $name] = app(\App\Services\DocumentService::class)->fileFor($employeeDocument, $employeeDocument->employee);

        return response($bytes, 200, [
            'Content-Type' => str_ends_with(strtolower($name), '.pdf') ? 'application/pdf' : 'application/octet-stream',
            'Content-Disposition' => (request()->boolean('inline') ? 'inline' : 'attachment').'; filename="'.addslashes($name).'"',
        ]);
    })->name('employee-documents.download')->whereNumber('employeeDocument');
    Route::get('/documents/{hrDocument}/file', function (\App\Models\HrDocument $hrDocument) {
        abort_unless($hrDocument->file_path && Storage::disk('local')->exists($hrDocument->file_path), 404);

        return Storage::disk('local')->response($hrDocument->file_path, $hrDocument->file_name);
    })->name('documents.template-file')->whereNumber('hrDocument')->middleware('can:documents.manage');
    Route::livewire('/onboarding', OnboardingChecklist::class)->name('onboarding')->middleware('can:employees.manage');
    Route::livewire('/profile-changes', ProfileChangeReview::class)->name('profile-changes')->middleware('can:profile-changes.review');
    Route::get('/employees/{employee}/id-document', function (Employee $employee) {
        abort_unless(auth()->user()->can('view', $employee), 403);
        $profile = $employee->profile;
        abort_unless($profile?->id_document_path && Storage::disk('local')->exists($profile->id_document_path), 404);

        return Storage::disk('local')->download($profile->id_document_path, $profile->id_document_name);
    })->name('employees.id-document')->whereNumber('employee');
    // Files on an employee's profile (certificates, payslips, résumé...). Only paths the
    // profile or one of its change requests points at can be opened, and only by
    // someone allowed to see that employee.
    Route::get('/employees/{employee}/files', function (Employee $employee) {
        abort_unless(auth()->user()->can('view', $employee), 403);
        $path = (string) request()->query('path');
        $known = $employee->profile?->files() ?? [];
        foreach ($employee->changeRequests()->get() as $request) {
            foreach ($request->changes as $change) {
                $known += \App\Models\EmployeeProfile::filesIn($change['payload'] ?? null);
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
    Route::livewire('/employees', EmployeeDirectory::class)->name('employees')->middleware('can:employees.view');
    Route::livewire('/employees/create', EmployeeForm::class)->name('employees.create')->middleware('can:employees.manage');
    Route::livewire('/employees/{employee}/work-details', EmployeeForm::class)->name('employees.work')->whereNumber('employee')->middleware('can:employees.manage');
    Route::livewire('/employees/{employee}', ProfileView::class)->name('employees.show')->whereNumber('employee');
    Route::livewire('/master-data', MasterData::class)->name('master-data')->middleware('can:master-data.manage');
    Route::livewire('/grades', \App\Livewire\Grades::class)->name('grades')->middleware('can:master-data.manage');
    Route::livewire('/document-types', \App\Livewire\DocumentTypes::class)->name('document-types')->middleware('can:master-data.manage');
    Route::livewire('/document-setup', \App\Livewire\DocumentSetup::class)->name('document-setup')->middleware('can:master-data.manage');
    Route::livewire('/document-requirements', \App\Livewire\DocumentRequirements::class)->name('document-requirements')->middleware('can:master-data.manage');
    Route::livewire('/role-assignments', \App\Livewire\RoleAssignment::class)->name('role-assignments')->middleware('can:employees.manage');
    Route::livewire('/company', CompanySetup::class)->name('company')->middleware('can:company.manage');
    Route::livewire('/roles', RoleManager::class)->name('roles')->middleware('can:roles.manage');
    Route::livewire('/users', \App\Livewire\UserManager::class)->name('users')->middleware('can:users.manage');
    Route::livewire('/reports', \App\Livewire\Reports::class)->name('reports')->middleware('can:reports.view');
    Route::livewire('/imports', \App\Livewire\Imports::class)->name('imports')->middleware('can:imports.manage');
    Route::livewire('/sent-emails', \App\Livewire\SentEmails::class)->name('sent-emails')->middleware('can:audit.view');
    Route::livewire('/audit-log', \App\Livewire\AuditLogView::class)->name('audit')->middleware('can:audit.view');
});
