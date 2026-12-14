<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    use BelongsToCompany, GeneratesCode;

    protected $fillable = ['company_id', 'code', 'name', 'level', 'description', 'is_active'];

    protected string $codePrefix = 'GR';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'level' => 'integer'];
    }
}
