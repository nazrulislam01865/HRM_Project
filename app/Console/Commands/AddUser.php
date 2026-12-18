<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Adds a sign-in account with a chosen role (for example a test Line Manager on the live server).
 * The password is asked for privately, so it never lands in shell history or a file.
 * If an employee record has the same work email, the account is linked to it (needed for My profile and My team).
 */
class AddUser extends Command
{
    protected $signature = 'hrm:add-user {email : Sign-in email} {--name= : Full name} {--role= : Role slug: super-admin, admin, line-manager or employee} {--company= : Company code, when there is more than one}';

    protected $description = 'Add a sign-in account with a role (asks for the password privately)';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give a valid email.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('An account with this email already exists. Change its role on the Users page instead.');

            return self::FAILURE;
        }

        $companies = Company::orderBy('id')->get();
        $company = $this->option('company')
            ? $companies->firstWhere('code', strtoupper($this->option('company')))
            : ($companies->count() === 1 ? $companies->first() : $companies->firstWhere('code', $this->choice('Company code', $companies->pluck('code')->all())));
        if (! $company) {
            $this->error('Company not found.');

            return self::FAILURE;
        }

        Role::ensureDefaults($company->id);
        $roles = Role::withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('slug')->orderByDesc('rank')->pluck('name', 'slug');
        $slug = $this->option('role') ?: $this->choice('Role', $roles->keys()->all(), 'employee');
        $role = Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->first();
        if (! $role) {
            $this->error('Unknown role. Use one of: '.$roles->keys()->implode(', '));

            return self::FAILURE;
        }

        $employee = Employee::withoutGlobalScopes()->where('company_id', $company->id)->whereRaw('lower(work_email) = ?', [$email])->first();
        if ($employee?->user_id) {
            $this->error("{$employee->display_name} already has a login. Change its role on the Users page instead.");

            return self::FAILURE;
        }
        $name = $this->option('name') ?: ($employee?->display_name ?? $this->ask('Full name'));

        $password = (string) $this->secret('Password (at least 12 characters)');
        if (strlen($password) < 12 || $password !== $this->secret('Repeat the password')) {
            $this->error('The password must be at least 12 characters and both entries must match.');

            return self::FAILURE;
        }

        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'company_id' => $company->id, 'role_id' => $role->id]);
        $employee?->forceFill(['user_id' => $user->id])->save();
        AuditLog::withoutGlobalScopes()->create([
            'company_id' => $company->id, 'actor_name' => 'Server command', 'event' => 'User account added',
            'record_type' => 'User', 'record_label' => $name.' ('.$role->name.')', 'changes' => ['role' => $role->name],
        ]);

        $this->info("Added {$email} as {$role->name}.");
        if ($employee) {
            $this->line("Linked to employee {$employee->employee_code} {$employee->display_name}.");
        } else {
            $this->warn('No employee record has this work email, so My profile and My team will be empty. Add the employee first if you need them.');
        }
        if ($slug === 'line-manager') {
            $this->line('Next: on Role, grade & reporting, set this person as the reporting manager of their team.');
        }

        return self::SUCCESS;
    }
}
