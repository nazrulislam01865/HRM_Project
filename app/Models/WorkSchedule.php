<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Working weekdays and hours, by work country or the company default. */
class WorkSchedule extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['days' => 'array', 'is_default' => 'boolean'];
    }
}
