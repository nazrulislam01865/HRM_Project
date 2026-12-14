<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    /** HR (employees.manage) sees every profile; everyone else only their own. */
    public function view(User $user, Employee $employee): bool
    {
        return $employee->user_id === $user->id || $user->hasPermission('employees.manage');
    }

    /** Only the employee edits their own profile; HR changes go through review. */
    public function update(User $user, Employee $employee): bool
    {
        return $employee->user_id === $user->id && $user->hasPermission('profile.self');
    }
}
