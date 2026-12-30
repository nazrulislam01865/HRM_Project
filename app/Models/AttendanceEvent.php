<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One raw punch. Rows are added, never changed: a wrong punch is put right by a correction. */
class AttendanceEvent extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const KINDS = ['in' => 'Check in', 'break' => 'Break started', 'resume' => 'Work resumed', 'out' => 'Check out', 'scan' => 'Terminal scan'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('A punch is never changed.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['work_date' => 'date', 'at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id')->withoutGlobalScopes();
    }

    /** Where the punch was made. */
    public function place(): string
    {
        return $this->device?->name ?? ($this->mode === 'remote' ? 'Home' : 'Office');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }
}
