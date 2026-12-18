<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Who approves a workflow, by type, and who is asked when that type finds nobody. */
class ApprovalRule extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'workflow', 'approver_type', 'approver_employee_id', 'approver_role_id',
        'fallback_type', 'fallback_employee_id', 'fallback_role_id', 'reassign_pending'];

    protected function casts(): array
    {
        return ['reassign_pending' => 'boolean'];
    }
}
