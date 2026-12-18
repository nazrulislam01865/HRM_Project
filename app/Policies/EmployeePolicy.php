<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use App\Support\Access;

class EmployeePolicy
{
    /**
     * The full profile: always your own; someone else's only with "employee_profiles.view"
     * and only inside your scope (own, team, department or all).
     */
    public function view(User $user, Employee $employee): bool
    {
        return $employee->user_id === $user->id
            || ($user->hasPermission('employee_profiles.view') && Access::reaches($user, $employee, 'employee_profiles'));
    }

    /** NID / passport number and file: your own, or with the sensitive-data key inside your scope. */
    public function viewSensitive(User $user, Employee $employee): bool
    {
        return $employee->user_id === $user->id
            || ($user->hasPermission('employee_profiles.sensitive') && Access::reaches($user, $employee, 'employee_profiles'));
    }

    /** Only the employee edits their own profile; HR changes go through review. */
    public function update(User $user, Employee $employee): bool
    {
        return $employee->user_id === $user->id && $user->hasPermission('profile.update');
    }

    /** Approve or reject this employee's change requests: never your own, and inside your scope. */
    public function review(User $user, Employee $employee): bool
    {
        return $employee->user_id !== $user->id
            && $user->hasPermission('profile_changes.approve')
            && Access::reaches($user, $employee, 'profile_changes');
    }
}
