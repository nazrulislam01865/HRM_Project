<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeDocument extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'footer',
        'company_id', 'employee_id', 'hr_document_id', 'title', 'version', 'status', 'source', 'content', 'is_html',
        'values', 'requires_signature', 'file_path', 'file_name', 'assigned_at', 'due_at', 'remind_before_due',
        'reminded_at', 'assigned_by', 'accepted_at', 'signature_name', 'viewed_at', 'signature_method',
        'signature_path', 'employee_comment', 'declined_at', 'response_type',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime', 'accepted_at' => 'datetime', 'due_at' => 'date', 'reminded_at' => 'datetime',
            'viewed_at' => 'datetime', 'declined_at' => 'datetime',
            'is_html' => 'boolean', 'values' => 'array', 'footer' => 'array', 'requires_signature' => 'boolean', 'remind_before_due' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('archived');
    }

    /** The employee ↔ HR conversation about this document, oldest first. */
    public function messages(): HasMany
    {
        return $this->hasMany(DocumentMessage::class)->oldest('id');
    }

    /** Clarification (a question) or decline (refuses to sign as it stands). */
    public function responseLabel(): string
    {
        return $this->response_type === 'decline' ? 'Declined - Awaiting HR' : 'Clarification Requested';
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(HrDocument::class, 'hr_document_id');
    }

    /** Sent to the employee (not a draft, not revoked). */
    public function scopeSent(Builder $query): Builder
    {
        return $query->where('status', 'sent');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by')->withoutGlobalScopes();
    }

    /** The template's category / type (kept on the template; the assignment is a snapshot of its text). */
    public function category(): string
    {
        return $this->template?->category ?? 'Other';
    }

    /** onboarding | career, for the employee's HR Documents filters. */
    public function stage(): string
    {
        return DocumentCategory::stageFor($this->template?->category);
    }

    /** Signing documents need a signature; the rest (e.g. salary revisions) are acknowledged. */
    public function verb(): string
    {
        return $this->requires_signature ? 'Sign' : 'Accept';
    }

    /** Waiting for the employee (pending or overdue, not declined). */
    public function needsAction(): bool
    {
        return in_array($this->state(), ['pending', 'overdue'], true);
    }

    /** What the employee sees. */
    public function employeeLabel(): string
    {
        return match ($this->state()) {
            'completed' => $this->requires_signature ? 'Signed & Accepted' : 'Acknowledged',
            'overdue' => 'Overdue',
            'declined' => $this->response_type === 'decline' ? 'Declined - Awaiting HR' : 'Awaiting HR Reply',
            default => $this->requires_signature ? 'Pending Your Signature' : 'Pending Acknowledgment',
        };
    }

    /** completed | overdue | pending | declined | draft | scheduled (waiting for the profile) | revoked */
    public function state(): string
    {
        if ($this->status !== 'sent') {
            return $this->status;
        }
        if ($this->accepted_at) {
            return 'completed';
        }
        if ($this->declined_at) {
            return 'declined';
        }

        return $this->due_at && $this->due_at->endOfDay()->isPast() ? 'overdue' : 'pending';
    }

    /** What a held ('scheduled') document waits for: the employee's portal login, or their submitted profile. */
    public function waitingFor(): string
    {
        return $this->employee?->user_id ? 'profile' : 'login';
    }

    public function stateLabel(): string
    {
        return match ($this->state()) {
            'completed' => 'Completed',
            'overdue' => 'Overdue',
            'draft' => 'Draft',
            'scheduled' => 'Waiting for '.$this->waitingFor(),
            'revoked' => 'Revoked',
            'declined' => $this->responseLabel(),
            default => $this->requires_signature ? 'Pending Signature' : 'Pending Review',
        };
    }

    public function stateClasses(): string
    {
        return match ($this->state()) {
            'completed' => 'bg-green-50 text-green-700 ring-green-200',
            'overdue' => 'bg-red-50 text-red-700 ring-red-200',
            'draft', 'revoked' => 'bg-slate-100 text-slate-600 ring-slate-200',
            'scheduled' => 'bg-sky-50 text-sky-700 ring-sky-200',
            'declined' => 'bg-purple-50 text-purple-700 ring-purple-200',
            default => 'bg-amber-50 text-amber-700 ring-amber-200',
        };
    }
}
