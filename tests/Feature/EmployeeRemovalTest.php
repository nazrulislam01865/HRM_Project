<?php

use App\Livewire\EmployeeDirectory;
use App\Livewire\Login;
use App\Livewire\ProfileView;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\HrDocument;
use App\Models\Role;
use App\Models\SentEmail;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** A company with a Super Admin, an Admin and an employee, each with a record. */
function removalCompany(string $code = 'RM'): array
{
    $company = Company::create(['name' => $code, 'code' => $code]);
    Role::ensureDefaults($company->id);
    $make = function (string $slug, string $no, string $name) use ($company) {
        $role = Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->first();
        $user = User::factory()->create(['company_id' => $company->id, 'role_id' => $role->id, 'name' => $name, 'password' => 'a-long-test-pass']);
        $employee = employeeFor($user, $company, $no);
        $employee->update(['display_name' => $name, 'first_name' => $name, 'last_name' => '', 'work_email' => $user->email]);

        return [$user, $employee->fresh()];
    };

    return [$company, $make('super-admin', 'E-1', 'Root'), $make('admin', 'E-2', 'Hana'), $make('employee', 'E-3', 'Zubair Quill')];
}

test('an Admin archives an employee: hidden, signed out, restorable, but may not delete', function () {
    [, [$super], [$admin], [$user, $employee]] = removalCompany();
    $this->actingAs($admin);

    Livewire::test(EmployeeDirectory::class)->assertSee('Zubair Quill')
        ->call('askArchive', $employee->id)->assertSee('Archive employee')
        ->call('archiveEmployee')->assertHasNoErrors();
    expect(Employee::whereKey($employee->id)->exists())->toBeFalse()
        ->and(Employee::onlyArchived()->count())->toBe(1)
        ->and($user->fresh()->is_active)->toBeFalse();

    // Still reachable: the archived list and their page.
    Livewire::test(EmployeeDirectory::class)->assertDontSee('Zubair Quill')->set('status', 'archived')->assertSee('Zubair Quill');
    $this->get(route('employees.show', $employee))->assertOk()->assertSee('Archived.');
    // The login cannot be switched back on around the archive.
    expect(fn () => app(AccessControl::class)->setLogin($user->fresh(), true, $super))->toThrow(ValidationException::class);
    expect($user->fresh()->is_active)->toBeFalse();

    Livewire::test(EmployeeDirectory::class)->call('askDelete', $employee->id)->assertForbidden();

    Livewire::test(EmployeeDirectory::class)->call('restoreEmployee', $employee->id);
    expect(Employee::whereKey($employee->id)->exists())->toBeTrue()->and($user->fresh()->is_active)->toBeTrue();
});

test('an archived employee cannot sign in, and restoring keeps a login off that was off before', function () {
    [, [$super], , [$user, $employee]] = removalCompany();
    $user->forceFill(['is_active' => false])->save();
    $this->actingAs($super);
    Livewire::test(ProfileView::class, ['employee' => $employee])->call('askArchive', $employee->id)->call('archiveEmployee')
        ->assertRedirect(route('employees.show', $employee));
    Livewire::test(EmployeeDirectory::class)->call('restoreEmployee', $employee->id);
    expect($user->fresh()->is_active)->toBeFalse();

    auth()->logout();
    Livewire::test(Login::class)->set('email', $user->email)->set('password', 'a-long-test-pass')->call('login')->assertHasErrors('email');
});

test('nobody removes themself or someone ranked the same or higher, and other companies are out of reach', function () {
    [, [$super, $superEmployee], [$admin, $adminEmployee], [$user, $employee]] = removalCompany();
    [, , , [, $foreign]] = removalCompany('ZZ');

    $this->actingAs($admin);
    Livewire::test(EmployeeDirectory::class)->call('askArchive', $superEmployee->id)->assertForbidden();
    Livewire::test(EmployeeDirectory::class)->call('askArchive', $adminEmployee->id)->assertForbidden();
    $this->actingAs($super);
    Livewire::test(EmployeeDirectory::class)->call('askDelete', $superEmployee->id)->assertForbidden();
    Livewire::test(EmployeeDirectory::class)->call('askDelete', $foreign->id)->assertNotFound();
    expect(Employee::withoutGlobalScopes()->whereKey($foreign->id)->exists())->toBeTrue();
    $this->actingAs($user);
    Livewire::test(EmployeeDirectory::class)->call('askArchive', $adminEmployee->id)->assertForbidden();
});

test('a Super Admin deletes an employee for good after typing the employee ID', function () {
    Storage::fake('local');
    [$company, [$super], , [$user, $employee]] = removalCompany();
    Storage::disk('local')->put('photos/x.jpg', 'x');
    Storage::disk('local')->put('templates/shared.pdf', 'x');
    $employee->update(['photo_path' => 'photos/x.jpg']);
    HrDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'title' => 'T', 'version' => '1', 'category' => 'C', 'source' => 'file', 'status' => 'active', 'file_path' => 'templates/shared.pdf']);
    EmployeeDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $employee->id, 'title' => 'T', 'version' => '1', 'source' => 'file', 'status' => 'sent', 'file_path' => 'templates/shared.pdf', 'assigned_at' => now()]);
    SentEmail::withoutGlobalScopes()->create(['company_id' => $company->id, 'to_address' => $employee->work_email, 'subject' => 'S', 'html' => 'h', 'mailer' => 'log', 'sent_at' => now()]);
    $this->actingAs($super);

    $page = Livewire::test(EmployeeDirectory::class)->call('askDelete', $employee->id)
        ->set('removeCode', 'wrong')->call('deleteEmployee')->assertHasErrors('removeCode');
    expect(Employee::whereKey($employee->id)->exists())->toBeTrue();
    $page->set('removeCode', 'e-3')->call('deleteEmployee')->assertHasNoErrors();

    expect(Employee::withArchived()->whereKey($employee->id)->exists())->toBeFalse()
        ->and(User::whereKey($user->id)->exists())->toBeFalse()
        ->and(EmployeeDocument::withoutGlobalScopes()->count())->toBe(0)
        ->and(SentEmail::withoutGlobalScopes()->count())->toBe(0)
        ->and(AuditLog::withoutGlobalScopes()->where('event', 'Employee deleted')->count())->toBe(1);
    Storage::disk('local')->assertMissing('photos/x.jpg');
    Storage::disk('local')->assertExists('templates/shared.pdf');
});

test('hrm:purge-people deletes the matching people and replaces their names everywhere else', function () {
    [$company, , [$admin, $adminEmployee], [$user, $employee]] = removalCompany();
    // A phone number other people share is not a trace of this person.
    $employee->update(['work_phone' => '01234567890']);
    $adminEmployee->update(['work_phone' => '01234567890']);
    $employee->profileRecord()->update(['data' => ['full_legal_name' => 'Zubair Quill', 'personal_email' => 'zq.private@mail.test']]);
    AuditLog::withoutGlobalScopes()->create(['company_id' => $company->id, 'actor_name' => 'Zubair Quill', 'event' => 'X', 'record_label' => 'E-3 Zubair Quill', 'changes' => ['email' => 'zq.private@mail.test', 'n' => 2]]);
    EmployeeDocument::withoutGlobalScopes()->create(['company_id' => $company->id, 'employee_id' => $adminEmployee->id, 'title' => 'Letter', 'version' => '1', 'source' => 'text', 'content' => 'Reporting to Zubair Quill.', 'status' => 'sent', 'assigned_at' => now()]);
    SentEmail::withoutGlobalScopes()->create(['company_id' => $company->id, 'to_address' => 'zq.private@mail.test', 'subject' => 'S', 'html' => 'h', 'mailer' => 'log', 'sent_at' => now()]);

    $this->artisan('hrm:purge-people', ['names' => ['zubair'], '--dry-run' => true])->assertSuccessful();
    expect(User::whereKey($user->id)->exists())->toBeTrue();

    $this->artisan('hrm:purge-people', ['names' => ['zubair']])->expectsConfirmation('Delete these people for good? This cannot be undone. Back up the database first.', 'yes')->assertSuccessful();

    $log = AuditLog::withoutGlobalScopes()->where('event', 'X')->first();
    expect(User::whereKey($user->id)->exists())->toBeFalse()
        ->and(User::whereKey($admin->id)->exists())->toBeTrue()
        ->and($adminEmployee->fresh()->work_phone)->toBe('01234567890')
        ->and($log->record_label)->toBe('E-3 Former employee')
        ->and($log->changes)->toBe(['email' => 'Former employee', 'n' => 2])
        ->and(EmployeeDocument::withoutGlobalScopes()->first()->content)->toBe('Reporting to Former employee.')
        ->and(SentEmail::withoutGlobalScopes()->count())->toBe(0)
        ->and(DB::table('audit_logs')->whereRaw("audit_logs::text ilike '%zubair%'")->count())->toBe(0);
});

test('hrm:purge-people never removes the last Super Admin', function () {
    [, [$super]] = removalCompany();
    $this->artisan('hrm:purge-people', ['names' => ['Root'], '--force' => true])->assertFailed();
    expect(User::whereKey($super->id)->exists())->toBeTrue();
});

test('hrm:review-accounts makes one working login per role and replaces the passwords on the next run', function () {
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Artisan::call('hrm:review-accounts');
    $first = Artisan::output();
    preg_match('/review\.employee@example\.com\s*\|\s*(\w{16})/', $first, $m);
    $employee = User::where('email', 'review.employee@example.com')->first();
    expect(User::where('company_id', $company->id)->get()->map(fn ($u) => $u->role->slug)->sort()->values()->all())->toBe(['admin', 'employee', 'line-manager', 'super-admin'])
        ->and(Hash::check($m[1], $employee->password))->toBeTrue()
        ->and(Employee::where('user_id', $employee->id)->first()->manager->work_email)->toBe('review.manager@example.com');

    Artisan::call('hrm:review-accounts');
    expect(Hash::check($m[1], $employee->fresh()->password))->toBeFalse()->and(User::count())->toBe(4)->and(Employee::count())->toBe(4);
    foreach (User::all() as $user) {
        $this->actingAs($user)->get('/')->assertOk();
    }
});
