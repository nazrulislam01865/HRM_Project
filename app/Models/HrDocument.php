<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrDocument extends Model
{
    use BelongsToCompany;

    public const CATEGORIES = ['Offer letter', 'Employment contract', 'Legal agreement', 'Company policy', 'Appointment letter', 'Policy acknowledgment', 'Other'];

    protected $fillable = ['company_id', 'title', 'category', 'version', 'source', 'content', 'file_path', 'file_name', 'updated_by', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withoutGlobalScopes();
    }

    /** Assign to an employee unless already assigned; returns true when a new row was created. */
    public function assignTo(Employee $employee): bool
    {
        [$assignment] = app(\App\Services\DocumentService::class)->assign($this, $employee);

        return $assignment !== null;
    }
}
