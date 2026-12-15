<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDraft extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'created_by', 'label', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withoutGlobalScopes();
    }
}
