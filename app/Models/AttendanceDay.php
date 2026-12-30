<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The processed day of one employee, worked out from punches, leave, holidays and corrections (App\Services\Attendance\DayBuilder). */
class AttendanceDay extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const STATUSES = ['working' => 'Working', 'present' => 'Present', 'late' => 'Late', 'early_exit' => 'Early exit', 'insufficient' => 'Insufficient hours', 'missing_checkout' => 'Missing check-out',
        'absent' => 'Absent', 'regularized' => 'Regularized', 'on_leave' => 'On leave', 'holiday' => 'Holiday', 'weekly_off' => 'Weekly off'];

    /** Days somebody should look at. */
    public const EXCEPTIONS = ['late', 'early_exit', 'insufficient', 'missing_checkout', 'absent'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['work_date' => 'date', 'check_in' => 'datetime', 'check_out' => 'datetime', 'rules' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(AttendancePolicy::class, 'attendance_policy_id')->withoutGlobalScopes();
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(AttendanceCorrection::class, 'attendance_correction_id')->withoutGlobalScopes();
    }

    /** A punch time on the employee's own clock. */
    public function clock(string $column): string
    {
        return $this->{$column}?->copy()->setTimezone($this->timezone)->format('H:i') ?? '';
    }

    public function hours(): string
    {
        return $this->net_minutes === null ? '' : intdiv($this->net_minutes, 60).'h '.str_pad((string) ($this->net_minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }
}
