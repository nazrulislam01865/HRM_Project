<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One saved change of an employee's line manager and dotted-line manager, with why and from when. */
class ReportingLineChange extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'employee_id', 'primary_manager_id', 'secondary_manager_id', 'effective_date', 'reason', 'before', 'after', 'created_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'before' => 'array', 'after' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('archived');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withoutGlobalScopes();
    }
}
