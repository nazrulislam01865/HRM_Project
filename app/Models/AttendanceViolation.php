<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** LA-22: a penalty the attendance rules propose. Nothing is deducted until HR approves it (App\Services\Attendance\Penalties). */
class AttendanceViolation extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const RULES = ['late' => 'Late arrivals', 'absent' => 'Absence'];

    public const ACTIONS = ['leave' => 'Leave deduction', 'payroll' => 'Payroll adjustment', 'warning' => 'Warning only'];

    public const STATUSES = ['pending' => 'Waiting for HR', 'approved' => 'Posted', 'rejected' => 'Rejected', 'reversed' => 'Reversed'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['month' => 'date', 'dates' => 'array', 'terms' => 'array', 'days' => 'float', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class)->withoutGlobalScopes();
    }

    public function reference(): string
    {
        return 'AV-'.$this->id;
    }
}
