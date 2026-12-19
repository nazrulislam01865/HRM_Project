<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every version a translation has had; the one with archived_at = null is live. */
class TranslationRevision extends Model
{
    protected $fillable = [
        'translation_id',
        'revision',
        'value',
        'source_hash',
        'source_version',
        'source_text',
        'origin',
        'changed_by',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'source_version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function translation(): BelongsTo
    {
        return $this->belongsTo(Translation::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo((string) config('auth.providers.users.model', 'App\Models\User'), 'changed_by');
    }
}
