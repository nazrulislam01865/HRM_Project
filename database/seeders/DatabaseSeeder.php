<?php

namespace Database\Seeders;

/*
|--------------------------------------------------------------------------
| LOCAL DEVELOPMENT TEST ACCOUNTS (never use on the live server)
|--------------------------------------------------------------------------
| Sign in at http://localhost:8000/login
|
| Role           | Email                     | Password
| ---------------|---------------------------|----------
| Super Admin    | admin@example.com         | password
| Super Admin 2  | super2@example.com        | (chosen by you, see below)
| Admin (HR)     | hr.admin@example.com      | password
| Line Manager   | manager@example.com       | password
| Employee       | li.wei@example.com        | password
|
| Second Super Admin (needed for the two-approver checks), run once locally:
|   php artisan hrm:add-user super2@example.com --name="Second Super" --role=super-admin
| It asks for the password privately.
|
| Live server accounts are NOT stored here. Create them over SSH with hrm:add-user
| and choose their passwords yourself.
*/

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\HrDocument;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Local development data only. The admin password is "password".
     */
    public function run(): void
    {
        $company = Company::firstOrCreate(['code' => 'DEMO'], ['name' => 'Demo Company']);

        $admin = Role::ensureDefaults($company->id);

        User::firstOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Demo Admin',
            'password' => 'password',
            'company_id' => $company->id,
            'role_id' => $admin->id,
        ]);

        $employeeRole = Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', 'employee')->first();

        $admin_user = User::where('email', 'admin@example.com')->first();
        // No sample notifications: every real notification links to the item it is about.

        if (! AuditLog::withoutGlobalScopes()->where('company_id', $company->id)->exists()) {
            foreach ([
                ['Role created', 'Role', 'Employee', ['permissions added' => ['profile.update', 'directory.view']], 6],
                ['Company settings updated', 'Company', $company->name, ['theme_primary' => ['from' => '#2563eb', 'to' => '#3b6fe0']], 4],
                ['Profile submission', 'Employee', 'Nusrat Jahan', ['status' => ['from' => 'Draft', 'to' => 'Submitted']], 2],
            ] as [$event, $type, $label, $changes, $daysAgo]) {
                AuditLog::withoutGlobalScopes()->create([
                    'company_id' => $company->id, 'actor_id' => $admin_user->id, 'actor_name' => $admin_user->name,
                    'event' => $event, 'record_type' => $type, 'record_label' => $label, 'changes' => $changes,
                ])->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
            }
        }

        $structure = [
            'Human Resources' => ['HR Manager', 'HR Executive'],
            'Finance' => ['Accountant', 'Finance Manager'],
            'Engineering' => ['Software Engineer', 'QA Engineer'],
        ];

        foreach ($structure as $department => $positions) {
            $dept = Department::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => $department]);
            foreach ($positions as $position) {
                Position::withoutGlobalScopes()->firstOrCreate([
                    'company_id' => $company->id, 'department_id' => $dept->id, 'name' => $position,
                ]);
            }
        }

        $sample = [
            ['Nusrat Jahan', 'nusrat.jahan@example.com', 'Human Resources', 'HR Executive', 'Dhaka', 'Bangladesh', '2024-01-15'],
            ['Ananya Rao', 'ananya.rao@example.com', 'Engineering', 'Software Engineer', 'Bengaluru', 'India', '2025-02-10'],
            ['Jordan Miller', 'jordan.miller@example.com', 'Finance', 'Accountant', 'Austin', 'United States', '2025-07-01'],
        ];
        foreach ($sample as [$name, $email, $dept, $pos, $city, $country, $joined]) {
            $d = Department::withoutGlobalScopes()->where('company_id', $company->id)->where('name', $dept)->first();
            $p = Position::withoutGlobalScopes()->where('department_id', $d->id)->where('name', $pos)->first();
            $employee = Employee::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'work_email' => $email],
                [
                    'employee_code' => Employee::nextCode($company->id), 'display_name' => $name,
                    'department_id' => $d->id, 'position_id' => $p->id, 'join_date' => $joined,
                    'work_country' => $country, 'office_city' => $city, 'employment_type' => 'Permanent',
                    'work_arrangement' => 'Office', 'status' => 'active',
                ]
            );
        }

        // Demo employee who can sign in and complete their own profile.
        $d = Department::withoutGlobalScopes()->where('company_id', $company->id)->where('name', 'Engineering')->first();
        $p = Position::withoutGlobalScopes()->where('department_id', $d->id)->where('name', 'QA Engineer')->first();
        $liWei = User::firstOrCreate(['email' => 'li.wei@example.com'], [
            'name' => 'Li Wei', 'password' => 'password', 'company_id' => $company->id, 'role_id' => $employeeRole->id,
        ]);
        Employee::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'work_email' => 'li.wei@example.com'],
            [
                'employee_code' => Employee::nextCode($company->id), 'display_name' => 'Li Wei',
                'department_id' => $d->id, 'position_id' => $p->id, 'join_date' => '2024-03-18',
                'work_country' => 'China', 'office_city' => 'Shanghai', 'employment_type' => 'Permanent',
                'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $liWei->id,
            ]
        );

        // The demo admin is also an employee, so "My profile" works for them too.
        $hrDept = Department::withoutGlobalScopes()->where('company_id', $company->id)->where('name', 'Human Resources')->first();
        $hrPos = Position::withoutGlobalScopes()->where('department_id', $hrDept->id)->where('name', 'HR Manager')->first();
        Employee::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'work_email' => 'admin@example.com'],
            [
                'employee_code' => Employee::nextCode($company->id), 'display_name' => 'Demo Admin',
                'department_id' => $hrDept->id, 'position_id' => $hrPos->id, 'join_date' => '2023-06-01',
                'work_country' => 'Bangladesh', 'office_city' => 'Dhaka', 'employment_type' => 'Permanent',
                'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $admin_user->id,
            ]
        );

        // Sample HR document templates; the employee demo account gets two to accept.
        $templates = [];
        foreach ([
            ['Offer Letter', 'Offer letter', '1.0', "Dear {{employee_name}},\n\n{{company_name}} is pleased to offer you the position of {{position}} in the {{department}} department, starting on {{join_date}}, at a monthly salary of {{monthly_salary}}.\n\nThis offer is subject to the terms of the company's standard employment agreement. Please sign to confirm you accept it."],
            ['Employee Handbook Acknowledgment', 'Policy acknowledgment', '1.0', 'By signing, you confirm that you have read and understood the Employee Handbook, including the code of conduct, attendance and leave rules.'],
            ['Remote Work Policy Acknowledgment', 'Company policy', '1.0', 'This policy explains when remote work is allowed and the security rules that apply. Sign to confirm you have read it.'],
        ] as [$title, $category, $version, $content]) {
            $templates[] = HrDocument::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'title' => $title],
                ['category' => $category, 'version' => $version, 'source' => 'text', 'content' => $content, 'updated_by' => $admin_user->id]
            );
        }
        $liWeiEmployee = Employee::withoutGlobalScopes()->where('company_id', $company->id)->where('work_email', 'li.wei@example.com')->first();
        foreach (array_slice($templates, 0, 2) as $template) {
            $template->assignTo($liWeiEmployee);
        }

        // A submitted profile with a pending address change, for the HR review screen.
        $nusrat = Employee::withoutGlobalScopes()->where('company_id', $company->id)->where('work_email', 'nusrat.jahan@example.com')->first();
        if ($nusrat && ! $nusrat->profile()->exists()) {
            $nusrat->profile()->create([
                'company_id' => $company->id,
                'data' => ['full_legal_name' => 'Nusrat Jahan', 'personal_email' => 'nusrat@example.org', 'personal_phone' => '+8801700000000',
                    'present_street' => '12 Example Road', 'present_city' => 'Dhaka', 'present_state' => 'Dhaka Division', 'present_postal' => '1207', 'present_country' => 'Bangladesh'],
                'education' => [], 'employment' => [], 'saved_sections' => ['personal', 'education', 'employment'],
            ]);
            $nusrat->changeRequests()->create([
                'company_id' => $company->id, 'reason' => 'I moved to a new address.',
                'changes' => [
                    ['key' => 'present_street', 'label' => 'Present Address / Street address', 'current' => '12 Example Road', 'requested' => '24 Demo Avenue', 'decision' => 'pending'],
                    ['key' => 'present_city', 'label' => 'Present Address / City', 'current' => 'Dhaka', 'requested' => 'Chattogram', 'decision' => 'pending'],
                ],
            ]);
        }

        // One demo account per role (Admin, Line Manager), on top of the Super Admin and Employee above.
        $this->call(DemoRolesSeeder::class);
    }
}
