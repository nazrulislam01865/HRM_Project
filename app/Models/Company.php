<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = ['name', 'code', 'logo_path', 'theme_primary', 'theme_accent', 'approval_settings'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    protected function casts(): array
    {
        return ['approval_settings' => 'array'];
    }

    /** Skip-weekends, warn-before and audit switches of the SLA engine, over the defaults. */
    public function approvalSettings(): array
    {
        return ($this->approval_settings ?? []) + config('approvals.defaults');
    }
}
