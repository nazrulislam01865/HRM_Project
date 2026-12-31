<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAssignment extends Model
{
    use BelongsToCompany;

    public const ACTIONS = ['onboarding' => 'Onboarding', 'promotion' => 'Promotion', 'transfer' => 'Transfer'];

    /** Changes made from Employee Access; they can be planned for a later day. */
    public const LIFECYCLE = ['transfer' => 'Department transfer', 'promotion' => 'Promotion', 'manager' => 'Manager change', 'termination' => 'Termination', 'rejoin' => 'Rejoin'];

    protected $fillable = [
        'company_id', 'employee_id', 'action_type', 'effective_date', 'department_id', 'position_id',
        'grade_id', 'manager_id', 'before', 'after', 'remarks', 'created_by', 'office_city', 'status',
    ];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'before' => 'array', 'after' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('archived');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withoutGlobalScopes();
    }
}
