<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\HrDocument;
use App\Models\LeaveRequest;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Archive, restore and permanently delete an employee.
 *
 * Archive keeps everything: the person leaves the everyday lists and can no longer sign in, and can be restored.
 * Delete is final: their record, profile, documents, leave, files, emails sent to them and their login go. What
 * they decided for other people stays, without a link to them, and the audit log keeps its history.
 */
class EmployeeRemoval
{
    /** Why $by may not archive or delete $employee, or null if they may. The permission itself is in EmployeePolicy. */
    public function refusal(User $by, Employee $employee): ?string
    {
        $user = $employee->user;

        return match (true) {
            $employee->user_id === $by->id => 'You cannot archive or delete your own record.',
            $user && ! $by->isSuperAdmin() && $user->rank() >= $by->rank() => 'You can only do this for people ranked below you.',
            $user && $user->isSuperAdmin() && app(AccessApprovals::class)->lastSuperAdmin($user) => 'There must always be at least one active Super Admin.',
            default => null,
        };
    }

    public function archive(Employee $employee): void
    {
        if ($employee->archived_at) {
            return;
        }
        DB::transaction(function () use ($employee) {
            $user = $employee->user;
            $employee->forceFill(['archived_at' => now(), 'archived_login' => (bool) $user?->is_active])->save();
            if ($user) {
                $user->forceFill(['is_active' => false, 'remember_token' => Str::random(60)])->save();
                $this->signOut($user->id);
                $this->rerouteApprovals($user->id);
            }
            AuditLog::record('Employee archived', 'Employee', $this->label($employee));
        });
    }

    public function restore(Employee $employee): void
    {
        if (! $employee->archived_at) {
            return;
        }
        DB::transaction(function () use ($employee) {
            if ($employee->archived_login) {
                $employee->user?->forceFill(['is_active' => true])->save();
            }
            $employee->forceFill(['archived_at' => null, 'archived_login' => false])->save();
            AuditLog::record('Employee restored', 'Employee', $this->label($employee));
        });
    }

    public function delete(Employee $employee): void
    {
        $files = $this->files($employee);

        DB::transaction(function () use ($employee) {
            $userId = $employee->user_id;
            $this->forgetNotifications($employee);
            DB::table('sent_emails')->where('company_id', $employee->company_id)
                ->whereIn(DB::raw('lower(to_address)'), array_map('mb_strtolower', array_filter([$employee->work_email, $employee->user?->email])))->delete();
            AuditLog::record('Employee deleted', 'Employee', $this->label($employee));
            $waiting = $userId ? $this->waitingFor($userId) : [];
            // Profile, documents, leave, assignments and requests go with the record (database cascade).
            $employee->delete();
            if ($userId) {
                $this->deleteUser($userId);
            }
            $this->reroute($waiting);
        });

        // Only after the database agreed, and never a file something else still uses (an HR template, for example).
        foreach ($files as $path) {
            if (! EmployeeDocument::withoutGlobalScopes()->where('file_path', $path)->exists()
                && ! HrDocument::withoutGlobalScopes()->where(fn ($q) => $q->where('file_path', $path)->orWhere('attachment_path', $path))->exists()) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    /** Remove a login with its sessions and notifications. */
    public function deleteUser(int $userId): void
    {
        $this->signOut($userId);
        DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $userId)->delete();
        DB::table('password_reset_tokens')->where('email', User::whereKey($userId)->value('email'))->delete();
        User::whereKey($userId)->delete();
    }

    private function signOut(int $userId): void
    {
        DB::table('sessions')->where('user_id', $userId)->delete();
    }

    /** @return array<int, int> employees whose waiting requests are with this user */
    private function waitingFor(int $userId): array
    {
        return ApprovalAssignment::withoutGlobalScopes()->where('approver_id', $userId)->where('status', 'pending')->pluck('employee_id')->unique()->all();
    }

    private function rerouteApprovals(int $userId): void
    {
        $this->reroute($this->waitingFor($userId));
    }

    /** Requests this person was to decide go to whoever the approver rule finds now. */
    private function reroute(array $employeeIds): void
    {
        foreach (Employee::withoutGlobalScopes()->whereIn('id', $employeeIds)->get() as $employee) {
            app(ApprovalRouting::class)->reassignPending($employee, 'approver left');
        }
    }

    /** Other people's notifications about this employee's documents and requests lead nowhere once they are gone. */
    private function forgetNotifications(Employee $employee): void
    {
        $ids = fn (string $model) => $model::withoutGlobalScopes()->where('employee_id', $employee->id)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $documents = $ids(EmployeeDocument::class);
        $about = ['document' => $documents, 'document_response' => $documents, 'profile_change' => $ids(ProfileChangeRequest::class),
            'approval' => $ids(ApprovalAssignment::class), 'leave_request' => $ids(LeaveRequest::class)];
        foreach (array_filter($about) as $type => $subjects) {
            DB::table('notifications')->whereRaw("data::jsonb->>'subject_type' = ?", [$type])
                ->whereIn(DB::raw("data::jsonb->>'subject_id'"), $subjects)->delete();
        }
    }

    /** @return array<int, string> every stored file that belongs to this employee */
    private function files(Employee $employee): array
    {
        $profile = $employee->profile()->withoutGlobalScopes()->first();
        $paths = [$employee->photo_path, $profile?->id_document_path, ...array_keys($profile?->files() ?? [])];
        foreach (ProfileChangeRequest::withoutGlobalScopes()->where('employee_id', $employee->id)->get() as $request) {
            foreach ($request->getAttribute('changes') ?? [] as $change) {
                $paths = [...$paths, ...array_keys(EmployeeProfile::filesIn($change['payload'] ?? null))];
            }
        }
        foreach (EmployeeDocument::withoutGlobalScopes()->where('employee_id', $employee->id)->get() as $document) {
            array_push($paths, $document->file_path, $document->signature_path);
        }
        array_push($paths, ...LeaveRequest::withoutGlobalScopes()->where('employee_id', $employee->id)->pluck('attachment_path')->all());

        return array_values(array_unique(array_filter($paths)));
    }

    private function label(Employee $employee): string
    {
        return $employee->employee_code.' '.$employee->display_name;
    }
}
