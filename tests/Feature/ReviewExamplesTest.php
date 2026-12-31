<?php

use App\Models\ApprovalAssignment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveAssignmentRule;
use App\Models\LeavePlan;
use App\Models\LeaveRule;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkSchedule;

it('adds only the missing review logins and sample requests of the review employee', function () {
    $company = Company::create(['name' => 'Review Co', 'code' => 'REV']);
    Role::ensureDefaults($company->id);
    WorkSchedule::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'General', 'days' => [1, 2, 3, 4, 5], 'is_default' => true]);
    $department = Department::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Engineering'])->id;
    $position = Position::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $department, 'name' => 'Engineer'])->id;
    $plan = LeavePlan::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Standard', 'effective_from' => '2025-01-01', 'status' => 'active']);
    $type = LeaveType::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'CL', 'name' => 'Casual Leave']);
    LeaveRule::withoutGlobalScopes()->create(['company_id' => $company->id, 'leave_plan_id' => $plan->id, 'leave_type_id' => $type->id, 'annual_days' => 10]);
    LeaveAssignmentRule::withoutGlobalScopes()->create(['company_id' => $company->id, 'leave_plan_id' => $plan->id]);
    foreach (['superadmin' => 'super-admin', 'hradmin' => 'admin', 'manager' => 'line-manager', 'employee' => 'employee'] as $who => $slug) {
        $user = User::create(['name' => $who, 'email' => "review.$who@example.com", 'password' => 'existing-password', 'company_id' => $company->id,
            'role_id' => Role::withoutGlobalScopes()->where('company_id', $company->id)->where('slug', $slug)->value('id')]);
        Employee::withoutGlobalScopes()->create(['company_id' => $company->id, 'department_id' => $department, 'position_id' => $position, 'employee_code' => "EMP-$who", 'display_name' => $who, 'work_email' => $user->email, 'status' => 'active', 'user_id' => $user->id,
            'join_date' => '2025-01-01', 'work_country' => 'Bangladesh', 'office_city' => 'Dhaka', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office']);
    }
    $before = User::pluck('password', 'email')->all();
    $password = 'a-long-review-password';
    $question = 'Add the review logins and sample requests to the company "Review Co"?';

    $this->artisan('hrm:review-examples')->expectsConfirmation($question, 'yes')
        ->expectsQuestion('Password for the new logins (at least 12 characters)', $password)
        ->expectsQuestion('Repeat the password', $password)
        ->assertSuccessful();
    // A second run asks for no password and adds nothing twice.
    $this->artisan('hrm:review-examples')->expectsConfirmation($question, 'yes')->assertSuccessful();

    $employee = Employee::withoutGlobalScopes()->where('user_id', User::where('email', 'review.employee@example.com')->value('id'))->sole();
    expect(User::count())->toBe(7)
        ->and(User::where('email', 'review.auditor@example.com')->sole()->role->slug)->toBe('auditor')
        ->and(array_intersect_key(User::pluck('password', 'email')->all(), $before))->toBe($before)
        ->and($employee->reporting_manager_id)->not->toBeNull()
        ->and(ApprovalAssignment::withoutGlobalScopes()->where('status', 'pending')->pluck('workflow')->sort()->values()->all())
        ->toBe(['attendance_corrections', 'leave_requests', 'profile_changes', 'wfh_requests']);

    // The pages that list the samples open.
    $admin = User::where('email', 'review.superadmin@example.com')->sole();
    $this->actingAs($admin)->get('/attendance/corrections')->assertOk();
    $this->actingAs($admin)->get('/approval-monitoring')->assertOk();
});

it('does nothing where the review company does not exist', function () {
    $this->artisan('hrm:review-examples')->assertFailed();
});
