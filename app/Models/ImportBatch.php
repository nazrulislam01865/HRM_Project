<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'created_by', 'module', 'file_name', 'valid_rows', 'error_rows', 'status', 'rows'];

    protected function casts(): array
    {
        return ['rows' => 'array'];
    }
}
