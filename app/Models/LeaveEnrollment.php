<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An HR override of the plan an employee would be matched to. */
class LeaveEnrollment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(LeavePlan::class, 'leave_plan_id')->withoutGlobalScopes();
    }
}
