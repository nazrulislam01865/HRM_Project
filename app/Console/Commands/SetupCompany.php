<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** First-time production setup: one company, its two default roles and the first HR admin. No demo data. */
class SetupCompany extends Command
{
    protected $signature = 'hrm:setup {--name= : Company name} {--admin-name= : Admin full name} {--admin-email= : Admin email}';

    protected $description = 'Create the first company, default roles and an HR admin account (production-safe, no demo data)';

    public function handle(): int
    {
        if (User::exists()) {
            $this->error('Users already exist. This command is only for a brand-new, empty system.');

            return self::FAILURE;
        }

        $companyName = $this->option('name') ?: $this->ask('Company name');
        $adminName = $this->option('admin-name') ?: $this->ask('Admin full name');
        $email = $this->option('admin-email') ?: $this->ask('Admin email (used to sign in)');
        $password = $this->secret('Admin password (at least 12 characters)');

        if (! $companyName || ! $adminName || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Company name, admin name and a valid email are required.');

            return self::FAILURE;
        }
        if (strlen((string) $password) < 12 || $password !== $this->secret('Repeat the password')) {
            $this->error('The password must be at least 12 characters and both entries must match.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($companyName, $adminName, $email, $password) {
            $company = Company::create(['name' => $companyName, 'code' => strtoupper(Str::limit(Str::slug($companyName, ''), 10, ''))]);

            $admin = Role::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'name' => 'Admin', 'is_system' => true, 'permissions' => array_keys(config('permissions')),
            ]);
            Role::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'name' => 'Employee', 'is_system' => false, 'permissions' => ['profile.self'],
            ]);

            User::create(['name' => $adminName, 'email' => $email, 'password' => $password, 'company_id' => $company->id, 'role_id' => $admin->id]);
        });

        $this->info("Done. Sign in as {$email}. Next: add departments and positions under Master Data Setup.");

        return self::SUCCESS;
    }
}
