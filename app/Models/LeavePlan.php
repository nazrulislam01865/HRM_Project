<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A named set of leave rules. */
class LeavePlan extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date'];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(LeaveRule::class)->withoutGlobalScopes();
    }
}
