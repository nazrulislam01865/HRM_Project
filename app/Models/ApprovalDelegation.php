<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** While an approver is away, the delegate may decide what the approver would (limited to one workflow or all). */
class ApprovalDelegation extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'approver_id', 'delegate_id', 'starts_on', 'ends_on', 'scope', 'sync_leave', 'notify', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'sync_leave' => 'boolean', 'notify' => 'boolean', 'is_active' => 'boolean'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id')->withoutGlobalScopes();
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id')->withoutGlobalScopes();
    }

    /** In force today. */
    public function scopeCurrent(Builder $q): Builder
    {
        $today = today()->toDateString();

        return $q->where('is_active', true)->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today);
    }

    /** active, scheduled, ended or off */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->ends_on->lt(today()) => 'ended',
            $this->starts_on->gt(today()) => 'scheduled',
            default => 'active',
        };
    }

    public function covers(string $workflow): bool
    {
        return $this->scope === 'all' ? (config("approvals.workflows.$workflow.delegable") ?? false) : $this->scope === $workflow;
    }
}
