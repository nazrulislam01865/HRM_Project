<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** A category of leave. It holds no days: those are set per plan. */
class LeaveType extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['half_day' => 'boolean', 'is_active' => 'boolean'];
    }
}
