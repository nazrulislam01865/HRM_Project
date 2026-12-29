<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One sign-in per built-in role, with neutral names, for checking each role (also on the live server).
 * Every run gives them new random passwords and shows them once; they are not stored anywhere readable.
 * The four people form one team: Employee -> Line Manager -> HR Admin -> Super Admin.
 */
class ReviewAccounts extends Command
{
    protected $signature = 'hrm:review-accounts {--company= : Company code, when there is more than one} {--domain=example.com : Email domain of the accounts}';

    protected $description = 'Create (or give new passwords to) one review login for each role';

    /** role slug => [name, email name, position] */
    public const ACCOUNTS = [
        'super-admin' => ['Review Super Admin', 'review.superadmin', 'System Administrator'],
        'admin' => ['Review HR Admin', 'review.hradmin', 'HR Administrator'],
        'line-manager' => ['Review Line Manager', 'review.manager', 'Team Manager'],
        'employee' => ['Review Employee', 'review.employee', 'Team Member'],
    ];

    public function handle(): int
    {
        $companies = Company::orderBy('id')->get();
        $company = $this->option('company') ? $companies->firstWhere('code', strtoupper($this->option('company'))) : ($companies->count() === 1 ? $companies->first() : null);
        if (! $company) {
            $this->error('Company not found. Use --company= with one of: '.$companies->pluck('code')->implode(', '));

            return self::FAILURE;
        }
        $domain = mb_strtolower(trim((string) $this->option('domain')));
        if (! filter_var('a@'.$domain, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give a valid email domain.');

            return self::FAILURE;
        }

        $rows = DB::transaction(function () use ($company, $domain) {
            Role::ensureDefaults($company->id);
            $department = Department::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => 'Review Team']);
            $managerId = null;
            $rows = [];
            foreach (self::ACCOUNTS as $slug => [$name, $local, $title]) {
                $email = $local.'@'.$domain;
                $role = Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->firstOrFail();
                $password = Str::password(16, symbols: false);

                $user = User::firstOrNew(['email' => $email]);
                $user->forceFill(['name' => $name, 'password' => $password, 'company_id' => $company->id, 'role_id' => $role->id, 'is_active' => true])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();

                $position = Position::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'department_id' => $department->id, 'name' => $title]);
                $employee = Employee::withoutGlobalScopes()->firstOrNew(['company_id' => $company->id, 'work_email' => $email]);
                if (! $employee->exists) {
                    $employee->fill(['employee_code' => Employee::nextCode($company->id), 'display_name' => $name, 'department_id' => $department->id,
                        'position_id' => $position->id, 'join_date' => today()->subYear(), 'work_country' => 'Bangladesh', 'office_city' => 'Dhaka',
                        'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active']);
                }
                $employee->forceFill(['user_id' => $user->id, 'reporting_manager_id' => $managerId, 'archived_at' => null, 'archived_login' => false])->save();
                $managerId = $employee->id;
                $rows[] = [$role->name, $email, $password];
            }
            AuditLog::withoutGlobalScopes()->create(['company_id' => $company->id, 'actor_name' => 'Server command', 'event' => 'Review accounts created',
                'record_type' => 'User', 'record_label' => 'One per role', 'changes' => null]);

            return $rows;
        });

        $this->table(['Role', 'Email', 'Password'], $rows);
        $this->warn('Shown once. Copy the passwords now; running this again replaces them.');

        return self::SUCCESS;
    }
}
