<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** What is expected against the shift, and what the rules propose when it is not met (App\Services\Attendance\Penalties). */
class AttendancePolicy extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const LATE_ACTIONS = ['none' => 'No action', 'leave' => 'Leave deduction', 'payroll' => 'Payroll adjustment', 'warning' => 'Warning only'];

    public const LATE_TRIGGERS = ['every' => 'Every time the number is reached', 'once' => 'Once a month'];

    public const ABSENCE_ACTIONS = ['none' => 'No action', 'warning' => 'Warning only', 'payroll' => 'Unpaid day (payroll adjustment)'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'date', 'late_days' => 'float'];
    }
}
