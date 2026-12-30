<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One CSV file from an attendance terminal and what came of it. */
class AttendanceImport extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const STATUSES = ['preview' => 'Not imported yet', 'completed' => 'Imported', 'cancelled' => 'Cancelled'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rows' => 'array'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id')->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
