<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A new translation waiting for review because a published one already exists. */
class TranslationSuggestion extends Model
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const EDITED = 'edited';

    public const REJECTED = 'rejected';

    public const SUPERSEDED = 'superseded';

    protected $fillable = [
        'source_id',
        'locale',
        'source_hash',
        'source_version',
        'source_text',
        'base_revision',
        'value',
        'final_value',
        'origin',
        'status',
        'generation_ref',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'source_version' => 'integer',
            'base_revision' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(TranslationSource::class, 'source_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo((string) config('auth.providers.users.model', 'App\Models\User'), 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }
}
