<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SlaPolicy extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'workflow', 'step', 'threshold_hours', 'reminder_hours', 'escalate_to', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'threshold_hours' => 'integer', 'reminder_hours' => 'integer'];
    }
}
