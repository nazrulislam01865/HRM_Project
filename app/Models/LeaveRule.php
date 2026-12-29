<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The entitlement and request controls for one leave type inside a plan. */
class LeaveRule extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['annual_days' => 'float', 'carry_limit' => 'float', 'max_days' => 'float', 'prorate' => 'boolean', 'count_off_days' => 'boolean', 'allow_backdated' => 'boolean', 'cancellable' => 'boolean'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id')->withoutGlobalScopes();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(LeavePlan::class, 'leave_plan_id')->withoutGlobalScopes();
    }
}
