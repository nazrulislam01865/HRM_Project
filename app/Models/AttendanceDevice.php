<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** LA-16: an attendance terminal. Its punches come in as a CSV file (App\Services\Attendance\TerminalImport). */
class AttendanceDevice extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'attendance_location_id')->withoutGlobalScopes();
    }
}
