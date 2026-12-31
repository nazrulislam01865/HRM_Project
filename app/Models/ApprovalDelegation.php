<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** While an approver is away, the delegate may decide what the approver would (for some processes or all). It gives no access: the delegate must be allowed to approve it anyway. */
class ApprovalDelegation extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'approver_id', 'delegate_id', 'starts_on', 'ends_on', 'processes', 'reason', 'sync_leave', 'notify', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['processes' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'sync_leave' => 'boolean', 'notify' => 'boolean', 'is_active' => 'boolean'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id')->withoutGlobalScopes();
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id')->withoutGlobalScopes();
    }

    /** In force today: between its dates or, when it follows leave, while the approver is on approved leave. */
    public function scopeCurrent(Builder $q): Builder
    {
        $today = today()->toDateString();

        return $q->where('is_active', true)->where(fn (Builder $w) => $w
            ->where(fn (Builder $d) => $d->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today))
            ->orWhere(fn (Builder $l) => $l->where('sync_leave', true)->whereIn('approver_id', self::absences()
                ->whereDate('leave_requests.start_date', '<=', $today)->select('employees.user_id'))));
    }

    /** Approved whole-day leave that is not over yet, with the person's login. */
    private static function absences(): Builder
    {
        return LeaveRequest::withoutGlobalScopes()->join('employees', 'employees.id', '=', 'leave_requests.employee_id')->whereNotNull('employees.user_id')
            ->whereIn('leave_requests.status', ['approved', 'cancel_pending'])->where('leave_requests.half_day', false)->whereDate('leave_requests.end_date', '>=', today());
    }

    /** The leave this delegation covers now or next, when it follows leave. */
    public function leave(): ?LeaveRequest
    {
        return $this->sync_leave ? self::absences()->where('employees.user_id', $this->approver_id)->orderBy('leave_requests.start_date')->select('leave_requests.*')->first() : null;
    }

    /** The last day it is in force this time. */
    public function lastDay(): ?Carbon
    {
        $leave = $this->leave();

        return $leave && $leave->start_date->lte(today()) ? $leave->end_date : $this->ends_on;
    }

    /** active, scheduled, standby (follows leave, none approved), ended or off */
    public function state(): string
    {
        if (! $this->is_active) {
            return 'off';
        }
        if ($this->sync_leave && ! ($this->ends_on?->gte(today()) && $this->starts_on->lte(today()))) {
            $leave = $this->leave();

            return $leave ? ($leave->start_date->gt(today()) ? 'scheduled' : 'active') : 'standby';
        }

        return match (true) {
            $this->ends_on->lt(today()) => 'ended',
            $this->starts_on->gt(today()) => 'scheduled',
            default => 'active',
        };
    }

    public function covers(string $process): bool
    {
        return $this->processes === null || in_array($process, $this->processes, true);
    }
}
