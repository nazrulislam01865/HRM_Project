<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local development only: one demo account per role, so each view can be tried.
 * Same password as the other demo accounts ("password"). Never run on the live server.
 *
 *   Super Admin   admin@example.com      (DatabaseSeeder)
 *   HR Administrator    hr.admin@example.com
 *   HR Executive        hr.executive@example.com
 *   Department Manager  dept.manager@example.com   Engineering
 *   Line Manager        manager@example.com        manages Li Wei and Ananya Rao
 *   Auditor             auditor@example.com
 *   Employee      li.wei@example.com     (DatabaseSeeder)
 *
 * Run: php artisan db:seed --class=DemoRolesSeeder
 */
class DemoRolesSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('code', 'DEMO')->firstOrFail();
        Role::ensureDefaults($company->id);
        $role = fn (string $slug) => Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->firstOrFail();

        $engineering = Department::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => 'Engineering']);
        $hr = Department::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => 'Human Resources']);

        $manager = $this->account($company, $role('line-manager'), 'Rahim Ahmed', 'manager@example.com',
            $engineering, 'Engineering Manager', 'Dhaka', 'Bangladesh', '2022-09-01');
        $this->account($company, $role('admin'), 'Farhana Islam', 'hr.admin@example.com',
            $hr, 'HR Executive', 'Dhaka', 'Bangladesh', '2023-02-12');

        $this->account($company, $role('hr-executive'), 'Nusrat Jahan', 'hr.executive@example.com',
            $hr, 'HR Officer', 'Dhaka', 'Bangladesh', '2024-01-15');
        $this->account($company, $role('department-manager'), 'Tanvir Hasan', 'dept.manager@example.com',
            $engineering, 'Head of Engineering', 'Dhaka', 'Bangladesh', '2021-04-11');
        $this->account($company, $role('auditor'), 'Sadia Karim', 'auditor@example.com',
            $hr, 'Internal Auditor', 'Dhaka', 'Bangladesh', '2023-08-06');

        // The Line Manager's team: Li Wei (can sign in) and Ananya Rao.
        Employee::withoutGlobalScopes()->where('company_id', $company->id)
            ->whereIn('work_email', ['li.wei@example.com', 'ananya.rao@example.com'])
            ->update(['reporting_manager_id' => $manager->id]);
    }

    /** A sign-in account with the given role, plus the employee record it belongs to. */
    private function account(Company $company, Role $role, string $name, string $email, Department $dept, string $position, string $city, string $country, string $joined): Employee
    {
        $user = User::firstOrCreate(['email' => $email], [
            'name' => $name, 'password' => 'password', 'company_id' => $company->id, 'role_id' => $role->id,
        ]);
        $user->forceFill(['role_id' => $role->id])->save();

        $pos = Position::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'department_id' => $dept->id, 'name' => $position]);

        $employee = Employee::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'work_email' => $email],
            [
                'employee_code' => Employee::nextCode($company->id), 'display_name' => $name,
                'department_id' => $dept->id, 'position_id' => $pos->id, 'join_date' => $joined,
                'work_country' => $country, 'office_city' => $city, 'employment_type' => 'Permanent',
                'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $user->id,
            ]
        );
        if ($employee->user_id !== $user->id) {
            $employee->forceFill(['user_id' => $user->id])->save();
        }

        return $employee;
    }
}
