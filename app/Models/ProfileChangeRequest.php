<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class ProfileChangeRequest extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'employee_id', 'reason', 'changes', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected static function booted(): void
    {
        static::created(function (self $request): void {
            $employee = $request->employee()->withoutGlobalScopes()->first();
            if (! $employee) {
                return;
            }

            // Only reviewers whose scope reaches this employee, and never the employee themself.
            $reviewers = User::withPermission('profile_changes.approve', $request->company_id)
                ->filter(fn (User $u) => $u->id !== $employee->user_id && \App\Support\Access::reaches($u, $employee, 'profile_changes'));
            foreach ($reviewers as $reviewer) {
                DatabaseNotification::forceCreate([
                    'id' => (string) Str::uuid(), 'type' => 'profile-change-submitted',
                    'notifiable_type' => User::class, 'notifiable_id' => $reviewer->id,
                    'data' => [
                        'title' => 'Profile change awaiting review',
                        'body' => $employee->display_name.' submitted changes for review.',
                        'action_url' => route('profile-changes'),
                        'subject_type' => 'profile_change', 'subject_id' => $request->id,
                    ],
                ]);
            }

            // The Line Manager is kept informed; HR decides.
            \App\Support\LineManager::inform($employee, 'profile_changes', 'Team member asked for a profile change',
                $employee->display_name.' submitted profile changes. HR will review them.', route('profile-changes'), 'profile_changes.approve');
        });
    }
}
