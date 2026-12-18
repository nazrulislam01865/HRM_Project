<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SlaEvent extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'policy_id', 'workflow', 'subject_id', 'type', 'to_user_id'];
}
