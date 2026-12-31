<?php

namespace App\Support;

use App\Models\ApprovalDelegation;
use App\Models\Employee;
use App\Models\User;
use App\Services\ApprovalRouting;

/**
 * Who decides for an employee, in order: their line manager, whoever is covering for that manager today,
 * the Department Head (HOD), the backup / acting HOD, then the HR Administrators.
 * People who are away with no cover, or deactivated, are skipped with a reason, so the page can explain it.
 */
class ApprovalChain
{
    /** @return array<int, array{role: string, label: string, user: ?User, note: ?string}> */
    public static function for(Employee $employee, string $process = 'personal_change'): array
    {
        $chain = [];
        $manager = $employee->reporting_manager_id ? Employee::withoutGlobalScopes()->find($employee->reporting_manager_id) : null;
        $managerUser = $manager?->user_id ? User::find($manager->user_id) : null;
        if ($managerUser) {
            $chain[] = ['role' => 'line_manager', 'label' => 'Line manager', 'user' => $managerUser, 'note' => null];
            foreach (self::cover($managerUser, $process) as $d) {
                $chain[] = ['role' => 'delegate', 'label' => 'Covering for '.$managerUser->name, 'user' => $d->delegate, 'note' => 'until '.$d->lastDay()?->format('d M Y')];
            }
        }
        $dept = $employee->department_id ? $employee->department()->withoutGlobalScopes()->first() : null;
        foreach (['head' => ['hod', 'Department Head (HOD)'], 'backupHead' => ['backup_hod', 'Backup / Acting HOD']] as $relation => [$role, $label]) {
            $headUser = $dept?->{$relation}?->user_id ? User::find($dept->{$relation}->user_id) : null;
            if ($headUser && $headUser->id !== $employee->user_id) {
                $chain[] = ['role' => $role, 'label' => $label, 'user' => $headUser, 'note' => $dept->sync_approvals ? null : 'approval sync is off'];
                foreach (self::cover($headUser, $process) as $d) {
                    $chain[] = ['role' => 'delegate', 'label' => 'Covering for '.$headUser->name, 'user' => $d->delegate, 'note' => 'until '.$d->lastDay()?->format('d M Y')];
                }
            }
        }
        $hr = ApprovalRouting::hrAdministrators($employee->company_id)->firstWhere('id', '!=', $employee->user_id);
        if ($hr) {
            $chain[] = ['role' => 'hr', 'label' => 'HR approvers', 'user' => $hr, 'note' => null];
        }

        return $chain;
    }

    /** Delegations that make someone cover for $approver today. @return \Illuminate\Support\Collection<int, ApprovalDelegation> */
    public static function cover(User $approver, string $process)
    {
        return ApprovalDelegation::withoutGlobalScopes()->with('delegate')->where('approver_id', $approver->id)->current()->get()
            ->filter(fn ($d) => $d->covers($process) && $d->delegate?->is_active);
    }

    /** Is this user away today, with a delegation in force? */
    public static function isAway(User $user): bool
    {
        return ApprovalDelegation::withoutGlobalScopes()->where('approver_id', $user->id)->current()->exists();
    }
}
