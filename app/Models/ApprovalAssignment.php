<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One request, routed to the person (or pool) who may decide it. */
class ApprovalAssignment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'workflow', 'subject_id', 'employee_id', 'approver_id', 'pool', 'role_id', 'resolved_as',
        'used_fallback', 'status', 'decided_by', 'decided_at', 'history'];

    protected function casts(): array
    {
        return ['used_fallback' => 'boolean', 'decided_at' => 'datetime', 'history' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id')->withoutGlobalScopes();
    }
}
