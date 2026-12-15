<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentMessage extends Model
{
    protected $fillable = ['employee_document_id', 'user_id', 'author', 'kind', 'body'];

    public const LABELS = [
        'clarification' => 'Asked for clarification',
        'decline' => 'Declined to sign',
        'reply' => 'HR replied',
        'revised' => 'HR revised the document',
        'withdrawn' => 'HR withdrew the document',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'employee_document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->kind] ?? ucfirst($this->kind);
    }
}
