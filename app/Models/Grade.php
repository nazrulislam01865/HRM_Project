<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grade extends Model
{
    use BelongsToCompany, GeneratesCode;

    protected $fillable = ['company_id', 'code', 'name', 'level', 'description', 'is_active'];

    protected string $codePrefix = 'GR';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'level' => 'integer'];
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function employees(): HasMany
    {
        // Archived people still hold their place, so it cannot be deleted from under them.
        return $this->hasMany(Employee::class)->withoutGlobalScope('archived');
    }

    /** Pill colour for the grade level, from the master list design. */
    public function badgeClass(): string
    {
        return match (true) {
            $this->level === 1 => 'bg-blue-600',
            $this->level === 2 => 'bg-cyan-600',
            $this->level === 3 => 'bg-indigo-600',
            $this->level === 4 => 'bg-violet-600',
            $this->level === 5 => 'bg-purple-600',
            $this->level === 6 => 'bg-rose-500',
            default => 'bg-slate-500',
        };
    }
}
