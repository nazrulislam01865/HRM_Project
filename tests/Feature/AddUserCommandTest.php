<?php

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('hrm:add-user adds an account with the chosen role and links the matching employee', function () {
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);
    $employee = employeeFor(null, $company, 'E-1');
    $employee->update(['work_email' => 'lead@acme.test']);

    test()->artisan('hrm:add-user', ['email' => 'lead@acme.test', '--role' => 'line-manager'])
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-test-pass')
        ->expectsQuestion('Repeat the password', 'a-long-test-pass')
        ->assertSuccessful();

    $user = User::where('email', 'lead@acme.test')->firstOrFail();
    expect($user->role->slug)->toBe('line-manager')
        ->and(Hash::check('a-long-test-pass', $user->password))->toBeTrue()
        ->and($employee->fresh()->user_id)->toBe($user->id);

    // A second account for the same email is refused.
    test()->artisan('hrm:add-user', ['email' => 'lead@acme.test', '--role' => 'admin'])->assertFailed();
});

test('hrm:add-user refuses a short or mismatched password', function () {
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);

    test()->artisan('hrm:add-user', ['email' => 'x@acme.test', '--role' => 'admin', '--name' => 'X'])
        ->expectsQuestion('Password (at least 12 characters)', 'short')
        ->assertFailed();
    expect(User::where('email', 'x@acme.test')->exists())->toBeFalse();
});
