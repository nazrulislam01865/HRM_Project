<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee asks to put a wrong or missing punch right. The punches themselves stay as they are. */
class AttendanceCorrection extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const TYPES = ['missing_out' => 'Missing check-out', 'missing_in' => 'Missing check-in', 'wrong_time' => 'Incorrect time', 'official_duty' => 'Official duty',
        'wfh' => 'Work from home', 'device' => 'Device failure', 'other' => 'Other'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['work_date' => 'date', 'proposed_in' => 'datetime', 'proposed_out' => 'datetime', 'original' => 'array', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }
}
