<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * The Line Manager of an employee is the portal user of their reporting manager. Line Managers are told only
 * about their team's leave (the leave module will call inform()); profile changes and documents are not sent to them.
 */
class LineManager
{
    /** The reporting manager's portal user, if they can see this branch for the employee. */
    public static function of(Employee $employee, string $branch): ?User
    {
        if (! $employee->reporting_manager_id) {
            return null;
        }
        $manager = Employee::withoutGlobalScopes()->find($employee->reporting_manager_id);
        $user = $manager?->user_id ? User::find($manager->user_id) : null;
        if (! $user || $user->id === $employee->user_id || ! $user->can($branch.'.view')) {
            return null;
        }

        return Access::reaches($user, $employee, $branch) ? $user : null;
    }

    /**
     * Tell the employee's Line Manager. Skipped when they would already hear about it as a decider
     * ($skipIfCan, e.g. profile_changes.approve), so nobody gets the same news twice.
     */
    public static function inform(Employee $employee, string $branch, string $title, string $body, string $url, ?string $skipIfCan = null): void
    {
        $user = self::of($employee, $branch);
        if (! $user || ($skipIfCan && $user->can($skipIfCan))) {
            return;
        }
        DatabaseNotification::forceCreate([
            'id' => (string) Str::uuid(), 'type' => 'line-manager-update',
            'notifiable_type' => User::class, 'notifiable_id' => $user->id,
            'data' => ['title' => $title, 'body' => $body, 'action_url' => $url],
        ]);
    }
}
