<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrDocument extends Model
{
    use BelongsToCompany;

    public const CATEGORIES = ['Offer letter', 'Employment contract', 'Legal agreement', 'Company policy', 'Appointment letter', 'Policy acknowledgment', 'Promotion letter', 'Salary revision', 'Other'];

    protected $fillable = [
        'footer',
        'company_id', 'title', 'category', 'version', 'status', 'source', 'content', 'is_html',
        'file_path', 'file_name', 'attachment_path', 'attachment_name', 'updated_by', 'archived_at',
    ];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'is_html' => 'boolean', 'footer' => 'array'];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withoutGlobalScopes();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /** Published, not archived: the templates HR can send to employees. */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->where('status', 'active');
    }

    public function statusLabel(): string
    {
        return $this->archived_at ? 'Archived' : ($this->status === 'draft' ? 'Draft' : 'Active');
    }

    /** Assign to an employee unless already assigned; returns true when a new row was created. */
    public function assignTo(Employee $employee): bool
    {
        [$assignment] = app(\App\Services\DocumentService::class)->assign($this, $employee);

        return $assignment !== null;
    }
}
