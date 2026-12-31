<?php

use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Support\Access;

/** A company with every built-in role, two departments and a reporting line: head > lead > staff; other is elsewhere. */
function catalogCompany(): array
{
    $company = Company::create(['name' => 'Acme', 'code' => 'ACME']);
    Role::ensureDefaults($company->id);
    $roles = Role::withoutGlobalScopes()->where('company_id', $company->id)->get()->keyBy('slug');
    $ops = Department::create(['company_id' => $company->id, 'name' => 'Ops']);
    $sales = Department::create(['company_id' => $company->id, 'name' => 'Sales']);
    $position = Position::create(['company_id' => $company->id, 'department_id' => $ops->id, 'name' => 'Officer']);
    $person = function (string $slug, Department $dept, ?Employee $manager = null, string $city = 'Dhaka') use ($company, $roles, $position) {
        static $n = 0;
        $user = User::factory()->create(['company_id' => $company->id, 'role_id' => $roles[$slug]->id]);

        return Employee::create(['company_id' => $company->id, 'employee_code' => 'C-'.(++$n), 'display_name' => $user->name, 'work_email' => $user->email, 'join_date' => '2024-01-01',
            'work_country' => 'Bangladesh', 'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'department_id' => $dept->id, 'position_id' => $position->id, 'office_city' => $city, 'reporting_manager_id' => $manager?->id, 'user_id' => $user->id]);
    };
    $head = $person('department-manager', $ops);
    $lead = $person('line-manager', $ops, $head);
    $staff = $person('employee', $ops, $lead);

    return ['company' => $company, 'roles' => $roles, 'ops' => $ops, 'sales' => $sales, 'head' => $head, 'lead' => $lead, 'staff' => $staff,
        'other' => $person('employee', $sales, null, 'Chittagong'), 'person' => $person];
}

function reachedBy(User $user, string $branch, ?string $also = null): array
{
    return Access::limit(Employee::withoutGlobalScopes(), $user->fresh(), $branch, $also)->orderBy('id')->pluck('id')->all();
}

test('the catalogue has 49 items and 229 actions, and every key it opens exists', function () {
    $opened = collect(Access::catalog())->flatMap(fn ($c) => $c['opens'])->map(fn ($k) => ltrim($k, '~'))->unique();
    expect(Access::catalog())->toHaveCount(229)
        ->and(collect(Access::catalog())->pluck('item')->unique())->toHaveCount(49)
        ->and($opened->diff(Access::keys())->all())->toBe([]);
});

test('the built-in roles start with the actions of their job', function () {
    ['roles' => $roles] = catalogCompany();
    $has = fn (string $slug, string $action) => $roles[$slug]->fresh()->configuration()['grants'][$action]['scope'] ?? null;

    expect($has('admin', 'leave_application.approve'))->toBe('all')
        ->and($has('admin', 'users.view'))->toBeNull()
        ->and($has('admin', 'roles_permissions.view'))->toBeNull()
        ->and($has('admin', 'approval_monitoring.view'))->toBe('all')
        ->and($has('hr-executive', 'employee_directory.create'))->toBe('all')
        ->and($has('hr-executive', 'leave_application.approve'))->toBeNull()
        ->and($has('hr-executive', 'monthly_attendance_closing.lock'))->toBeNull()
        ->and($has('auditor', 'payroll_handoff.view'))->toBe('all')
        ->and($has('auditor', 'payroll_handoff.export'))->toBeNull()
        ->and($has('department-manager', 'leave_application.approve'))->toBe('department')
        ->and($has('line-manager', 'leave_application.approve'))->toBe('direct')
        ->and($has('line-manager', 'personal_information.edit'))->toBeNull()
        ->and($has('employee', 'leave_application.apply'))->toBe('own')
        ->and($has('employee', 'employee_directory.create'))->toBeNull()     // nobody adds an employee for themself
        ->and($roles['super-admin']->configuration()['grants'])->toHaveCount(229);
});

test('each scope reaches the people it names', function () {
    $c = catalogCompany();
    [$head, $lead, $staff, $other] = [$c['head']->id, $c['lead']->id, $c['staff']->id, $c['other']->id];
    $role = Role::create(['company_id' => $c['company']->id, 'name' => 'Custom']);
    $boss = $c['head']->user;
    $boss->update(['role_id' => $role->id]);
    $reach = function (string $scope, array $custom = []) use ($role, $boss) {
        $role->update(['grants' => ['attendance_records.view' => ['scope' => $scope, 'custom' => $custom]], 'fields' => []]);

        return reachedBy($boss, 'attendance_records');
    };

    // Your own record is always included.
    expect($reach('own'))->toBe([$head])
        ->and($reach('direct'))->toBe([$head, $lead])
        ->and($reach('reports'))->toBe([$head, $lead, $staff])
        ->and($reach('department'))->toBe([$head, $lead, $staff])
        ->and($reach('departments', ['departments' => [$c['sales']->id]]))->toBe([$head, $other])
        ->and($reach('branches', ['offices' => ['Chittagong']]))->toBe([$head, $other])
        ->and($reach('custom', ['employees' => [$staff]]))->toBe([$head, $staff])
        ->and($reach('all'))->toBe([$head, $lead, $staff, $other]);
});

test('every action keeps its own scope, and self only opens nothing about others', function () {
    $c = catalogCompany();
    $role = Role::create(['company_id' => $c['company']->id, 'name' => 'Custom', 'fields' => [], 'grants' => [
        'leave_application.view' => ['scope' => 'department'], 'leave_application.approve' => ['scope' => 'direct'], 'attendance_records.view' => ['scope' => 'own']]]);
    $boss = $c['head']->user;
    $boss->update(['role_id' => $role->id]);
    $boss = $boss->fresh();

    expect($boss->may('leave_application.view', $c['staff']))->toBeTrue()
        ->and($boss->may('leave_application.approve', $c['staff']))->toBeFalse()
        ->and($boss->may('leave_application.approve', $c['lead']))->toBeTrue()
        ->and($boss->hasPermission('my_attendance.view'))->toBeTrue()
        ->and($boss->hasPermission('attendance_records.view'))->toBeFalse();
});

test('the scope of an assignment narrows a role and never widens it', function () {
    $c = catalogCompany();
    $user = $c['staff']->user;
    $assign = fn (Role $role, string $scope, array $custom = []) => UserRole::create(['company_id' => $c['company']->id, 'user_id' => $user->id, 'role_id' => $role->id,
        'kind' => 'permanent', 'status' => 'active', 'starts_on' => today(), 'reason' => 'x', 'scope' => $scope, 'scope_custom' => $custom]);

    $hr = $assign($c['roles']['admin'], 'departments', ['departments' => [$c['sales']->id]]);
    expect(reachedBy($user, 'employee_profiles'))->toBe([$c['staff']->id, $c['other']->id])
        ->and($user->fresh()->may('leave_application.approve', $c['other']))->toBeTrue()
        ->and($user->fresh()->may('leave_application.approve', $c['lead']))->toBeFalse();

    $hr->delete();
    $assign($c['roles']['line-manager'], 'all');
    expect(reachedBy($user, 'employee_profiles'))->toBe([$c['staff']->id]);        // nobody reports to them, company-wide or not
});

test('a field needs both the field access and the item, in the same role', function () {
    $c = catalogCompany();
    [$boss, $staff] = [$c['head']->user, $c['staff']];
    $see = function (array $grants, array $fields) use ($c, $boss, $staff) {
        $role = Role::firstOrNew(['company_id' => $c['company']->id, 'name' => 'Custom']);
        $role->fill(['grants' => $grants, 'fields' => $fields])->save();
        $boss->update(['role_id' => $role->id]);

        return Access::seesFields($boss->fresh(), $staff, 'contact');
    };
    $view = ['personal_information.view' => ['scope' => 'department']];

    expect($see($view, ['contact' => ['view' => true]]))->toBeTrue()
        ->and($see($view, ['contact' => ['view' => false]]))->toBeFalse()
        ->and($see($view, ['contact' => ['view' => true, 'self' => true]]))->toBeFalse()
        ->and($see(['employment_information.view' => ['scope' => 'department']], ['contact' => ['view' => true]]))->toBeFalse()
        ->and(Access::seesFields($c['staff']->user, $staff, 'contact'))->toBeTrue();
});
