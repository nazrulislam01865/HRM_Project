<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change that waits for approval and has no table of its own: a new employee, a policy, a month to close... */
class ProcessRequest extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'process', 'requester_id', 'employee_id', 'subject_id', 'subject_key', 'title', 'payload', 'status', 'decision_note', 'decided_at'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withoutGlobalScopes();
    }
}
