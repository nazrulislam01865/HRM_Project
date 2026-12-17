<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** A custom template variable kept in the company's variable library (see DocumentService). */
class DocumentVariable extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'key', 'label', 'source', 'profile_field', 'default_value', 'created_by'];
}
