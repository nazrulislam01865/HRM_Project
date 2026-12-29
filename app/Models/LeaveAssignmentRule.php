<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Which employees get which plan. The highest priority match wins. */
class LeaveAssignmentRule extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(LeavePlan::class, 'leave_plan_id')->withoutGlobalScopes();
    }
}
