<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether one document is mandatory, optional or not needed for everyone, an access role or a job position. */
class DocumentRequirement extends Model
{
    use BelongsToCompany;

    public const LEVELS = ['mandatory' => 'Mandatory', 'optional' => 'Optional', 'not_needed' => 'Not needed'];

    public const SCOPES = ['all' => 'All employees', 'role' => 'Access role', 'position' => 'Job position'];

    protected $fillable = ['company_id', 'employee_document_type_id', 'scope_type', 'scope_id', 'requirement'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocumentType::class, 'employee_document_type_id');
    }
}
