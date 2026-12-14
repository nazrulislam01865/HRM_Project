<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeProfile extends Model
{
    use BelongsToCompany;

    public const SECTIONS = ['personal' => 'Personal Information', 'education' => 'Education', 'employment' => 'Employment History', 'documents' => 'Documents'];

    protected $fillable = [
        'company_id', 'employee_id', 'data', 'education', 'employment',
        'id_document_path', 'id_document_name', 'saved_sections', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'education' => 'array', 'employment' => 'array',
            'saved_sections' => 'array', 'submitted_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isSectionSaved(string $section): bool
    {
        return in_array($section, $this->saved_sections ?? [], true);
    }

    public function markSaved(string $section): void
    {
        $this->saved_sections = array_values(array_unique([...($this->saved_sections ?? []), $section]));
    }
}
