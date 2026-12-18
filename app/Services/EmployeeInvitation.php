<?php

namespace App\Services;

use App\Mail\EmployeeInvited;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Gives an employee their portal login: creates it, emails a temporary password, and sends the HR
 * documents that were held because the employee had no way to open them yet.
 */
class EmployeeInvitation
{
    /** @return string what happened, for the status message */
    public function invite(Employee $employee): string
    {
        if ($employee->user_id) {
            return $employee->display_name.' already has a login.';
        }
        $password = Str::password(12, symbols: false);
        $user = User::create([
            'name' => $employee->display_name, 'email' => $employee->work_email,
            'password' => $password, 'company_id' => $employee->company_id,
            'role_id' => Role::where('company_id', $employee->company_id)->where('slug', 'employee')->value('id'),
        ]);
        $employee->update(['user_id' => $user->id]);
        if (app()->isLocal() || in_array(config('mail.default'), ['log', 'array'], true)) {
            // No real mail is configured (local development, or a server still on the log mailer), so HR
            // sees the login once on screen. This stops by itself once a real mailer is set in .env.
            session()->flash('credentials', ['email' => $employee->work_email, 'password' => $password]);
        }
        try {
            Mail::to($employee->work_email)->send(new EmployeeInvited($employee->fresh('company'), $password));
            $message = 'Login details were emailed to '.$employee->work_email.'.';
        } catch (\Throwable $e) {
            report($e);
            $message = 'The login was created but the email could not be sent.';
        }
        \App\Models\AuditLog::record('Employee invited to the portal', 'Employee', $employee->employee_code.' '.$employee->display_name);

        // Documents held for the login: those that need nothing more go out now, the rest keep waiting for the profile.
        [$sent] = app(DocumentService::class)->releaseWaiting($employee->fresh());
        if ($sent) {
            $message .= ' Sent '.implode(', ', $sent).' for acknowledgment.';
        }

        return $message;
    }
}
