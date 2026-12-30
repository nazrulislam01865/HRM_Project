<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\ApprovalRouting;
use App\Services\ProfileChangeDecision;
use App\Support\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProfileChangeRequest extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'employee_id', 'reason', 'changes', 'status', 'decided_by', 'decided_at',
        'follow_up', 'appeal_note', 'appealed_at', 'appeal_reply', 'appeal_decided_by', 'appeal_decided_at'];

    /** Rejections still waiting on the employee (open) or on a second reviewer (appealed). */
    public const UNRESOLVED = ['open', 'appealed'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'decided_at' => 'datetime', 'appealed_at' => 'datetime', 'appeal_decided_at' => 'datetime'];
    }

    /** The approvals of this request, one for each step it reached. */
    public function assignment(): HasOne
    {
        return $this->hasOne(ApprovalAssignment::class, 'subject_id')->withoutGlobalScopes()->where('workflow', 'profile_changes');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('archived');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return array<int, array<string, mixed>> */
    public function rejectedChanges(): array
    {
        return array_values(array_filter($this->getAttribute('changes') ?? [], fn ($c) => ($c['decision'] ?? null) === 'rejected'));
    }

    /** The employee may keep things as they were only when no rejected item was taken off their profile. */
    public function canKeep(): bool
    {
        return ! collect($this->rejectedChanges())->contains(fn ($c) => ! empty($c['initial']));
    }

    /**
     * Who can give a second review: approvers ranked above the person who rejected it (a Super Admin when an
     * Admin rejected; another Super Admin when a Super Admin did). Never the employee or the first reviewer.
     */
    public function secondReviewers(): Collection
    {
        $employee = $this->employee()->withoutGlobalScopes()->first();
        $decider = $this->decider;
        if (! $employee) {
            return collect();
        }

        return User::withPermission('profile_changes.approve', $this->company_id)
            ->filter(fn (User $u) => $u->is_active && $u->id !== $employee->user_id && $u->id !== $this->decided_by
                && ($decider && ! $decider->isSuperAdmin() ? $u->rank() > $decider->rank() : $u->isSuperAdmin())
                && Access::reaches($u, $employee, 'profile_changes'))
            ->values();
    }

    /** An HR admin's own profile is checked by a Super Admin only: HR does not approve HR. */
    public static function needsSuperAdmin(?User $requester): bool
    {
        return $requester && ! $requester->isSuperAdmin() && $requester->hasPermission('profile_changes.approve');
    }

    protected static function booted(): void
    {
        static::created(function (self $request): void {
            // Sending the rejected information again settles the earlier rejection.
            $keys = collect($request->getAttribute('changes'))->pluck('key')->all();
            static::withoutGlobalScopes()->where('employee_id', $request->employee_id)->where('id', '!=', $request->id)
                ->where('follow_up', 'open')->get()
                ->filter(fn (self $old) => collect($old->rejectedChanges())->pluck('key')->diff($keys)->isEmpty())
                ->each(fn (self $old) => $old->update(['follow_up' => 'fixed']));

            $employee = $request->employee()->withoutGlobalScopes()->first();
            if (! $employee) {
                return;
            }

            // Route it from the employee's own record: the rule says who (reporting manager, HR, a role...).
            $assignment = app(ApprovalRouting::class)->assign('profile_changes', $request->id, $employee);

            // The workflow is set to need no approval.
            if ($assignment?->status === 'approved') {
                app(ProfileChangeDecision::class)->decide($request, 'approved', $keys, '', null, true);

                return;
            }

            // HR approvers (the default rule): only reviewers whose scope reaches this employee, never the employee themself.
            // A Super Admin only when no one else can decide (for example, the request is from HR itself).
            if ($assignment?->pool === 'hr' || $assignment?->resolved_as === 'nobody') {
                $requester = $employee->user_id ? User::find($employee->user_id) : null;
                $reviewers = User::firstLine(User::withPermission('profile_changes.approve', $request->company_id)
                    ->filter(fn (User $u) => $u->is_active && $u->id !== $employee->user_id && Access::reaches($u, $employee, 'profile_changes')
                    && (! self::needsSuperAdmin($requester) || $u->isSuperAdmin())));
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
            }

            // Line Managers are not told about profile changes; they hear only about their team's leave.
            // (When the rule routes the request to them, they get the approval notification above instead.)
        });
    }
}
