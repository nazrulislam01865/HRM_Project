<?php

namespace App\Support;

use App\Models\ApprovalDelegation;
use App\Models\Employee;
use App\Models\User;
use App\Services\ApprovalRouting;

/**
 * Who decides for an employee, in order: their line manager, whoever is covering for that manager today,
 * the Department Head (HOD), the backup / acting HOD, then everyone holding the approve permission (HR).
 * People who are away with no cover, or deactivated, are skipped with a reason, so the page can explain it.
 */
class ApprovalChain
{
    /** @return array<int, array{role: string, label: string, user: ?User, note: ?string}> */
    public static function for(Employee $employee, string $workflow = 'profile_changes'): array
    {
        $chain = [];
        $manager = $employee->reporting_manager_id ? Employee::withoutGlobalScopes()->find($employee->reporting_manager_id) : null;
        $managerUser = $manager?->user_id ? User::find($manager->user_id) : null;
        if ($managerUser) {
            $chain[] = ['role' => 'line_manager', 'label' => 'Line manager', 'user' => $managerUser, 'note' => null];
            foreach (self::cover($managerUser, $workflow) as $d) {
                $chain[] = ['role' => 'delegate', 'label' => 'Covering for '.$managerUser->name, 'user' => $d->delegate, 'note' => 'until '.$d->ends_on->format('d M Y')];
            }
        }
        $dept = $employee->department_id ? $employee->department()->withoutGlobalScopes()->first() : null;
        foreach (['head' => ['hod', 'Department Head (HOD)'], 'backupHead' => ['backup_hod', 'Backup / Acting HOD']] as $relation => [$role, $label]) {
            $headUser = $dept?->{$relation}?->user_id ? User::find($dept->{$relation}->user_id) : null;
            if ($headUser && $headUser->id !== $employee->user_id) {
                $chain[] = ['role' => $role, 'label' => $label, 'user' => $headUser, 'note' => $dept->sync_approvals ? null : 'approval sync is off'];
                foreach (self::cover($headUser, $workflow) as $d) {
                    $chain[] = ['role' => 'delegate', 'label' => 'Covering for '.$headUser->name, 'user' => $d->delegate, 'note' => 'until '.$d->ends_on->format('d M Y')];
                }
            }
        }
        $key = ApprovalRouting::hrKey($workflow);
        if ($key) {
            $hr = User::firstLine(User::withPermission($key, $employee->company_id)->where('is_active', true)->where('id', '!=', $employee->user_id))->first();
            if ($hr) {
                $chain[] = ['role' => 'hr', 'label' => 'HR approvers', 'user' => $hr, 'note' => null];
            }
        }

        return $chain;
    }

    /** Delegations that make someone cover for $approver today. @return \Illuminate\Support\Collection<int, ApprovalDelegation> */
    public static function cover(User $approver, string $workflow)
    {
        return ApprovalDelegation::withoutGlobalScopes()->with('delegate')->where('approver_id', $approver->id)->current()->get()
            ->filter(fn ($d) => $d->covers($workflow) && $d->delegate?->is_active);
    }

    /** Is this user away today, with a delegation in force? */
    public static function isAway(User $user): bool
    {
        return ApprovalDelegation::withoutGlobalScopes()->where('approver_id', $user->id)->current()->exists();
    }

    /** Where an overdue item goes: the first person at the chosen level. */
    public static function escalationTarget(Employee $employee, string $workflow, string $level): ?User
    {
        $role = $level;
        foreach (self::for($employee, $workflow) as $step) {
            if ($step['role'] === $role && $step['user']?->is_active && ! self::isAway($step['user'])) {
                return $step['user'];
            }
        }
        // Chosen level missing or away: the next person who is present.
        foreach (self::for($employee, $workflow) as $step) {
            if ($step['role'] !== 'line_manager' && $step['user']?->is_active && ! self::isAway($step['user'])) {
                return $step['user'];
            }
        }

        return null;
    }
}
