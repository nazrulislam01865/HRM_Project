<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Position extends Model
{
    use BelongsToCompany, GeneratesCode;

    protected $fillable = ['company_id', 'code', 'department_id', 'grade_id', 'name', 'is_active'];

    protected string $codePrefix = 'POS';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function employees(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        // Archived people still hold their place, so it cannot be deleted from under them.
        return $this->hasMany(Employee::class)->withoutGlobalScope('archived');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }
}
