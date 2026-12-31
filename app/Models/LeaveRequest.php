<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One application for leave. */
class LeaveRequest extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const ACTIVE = ['pending', 'approved', 'cancel_pending'];

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'cancel_pending' => 'Cancellation pending', 'cancelled' => 'Cancelled', 'draft' => 'Draft'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'half_day' => 'boolean', 'days' => 'float', 'charged_dates' => 'array', 'waiting_since' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** Charged days between two dates (Y-m-d), for a request that runs over the end of a month. */
    public function daysWithin(string $from, string $to): float
    {
        return count(array_filter($this->charged_dates ?? [], fn ($d) => $d >= $from && $d <= $to)) * ($this->half_day ? 0.5 : 1);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id')->withoutGlobalScopes();
    }
}
