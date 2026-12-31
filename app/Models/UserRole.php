<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One role assignment request and its life: pending until a Super Admin decides, then active (extra and
 * temporary roles) or applied (a main-role change). Temporary roles end by themselves after ends_on.
 */
class UserRole extends Model
{
    use BelongsToCompany;

    public const KINDS = ['permanent' => 'Permanent', 'temporary' => 'Temporary / acting', 'main' => 'Main role change'];

    public const STATUSES = ['pending' => 'Waiting for approval', 'active' => 'Active', 'applied' => 'Applied', 'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn', 'revoked' => 'Removed', 'expired' => 'Ended'];

    protected $fillable = ['company_id', 'user_id', 'role_id', 'kind', 'status', 'starts_on', 'ends_on', 'scope', 'scope_custom', 'department_id', 'reason',
        'requested_by', 'decided_by', 'decided_at', 'decision_note', 'compensating', 'warned_week_at', 'warned_day_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime', 'compensating' => 'boolean', 'scope_custom' => 'array',
            'warned_week_at' => 'datetime', 'warned_day_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => User::$accessVersion++);
        static::deleted(fn () => User::$accessVersion++);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScopes();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Extra roles that give access today. */
    public function scopeInEffect(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('status', 'active')->whereIn('kind', ['permanent', 'temporary'])
            ->whereDate('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    public function isInEffect(): bool
    {
        return $this->status === 'active' && $this->kind !== 'main' && $this->starts_on->lte(today())
            && (! $this->ends_on || $this->ends_on->gte(today()));
    }

    /** Whole days left before a temporary role ends (0 = ends today). */
    public function daysLeft(): ?int
    {
        return $this->ends_on ? (int) today()->diffInDays($this->ends_on, false) : null;
    }
}
