<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in the closing of a month: closed, reopened or exported for payroll. Rows are only added. */
class AttendanceClosing extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const ACTIONS = ['lock' => 'Closed', 'reopen' => 'Reopened', 'export' => 'Exported for payroll'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['month' => 'date'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
