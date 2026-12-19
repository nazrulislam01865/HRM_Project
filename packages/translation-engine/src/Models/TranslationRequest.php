<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One piece of translation work in the queue (one field, one language, one English version). */
class TranslationRequest extends Model
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const SUPERSEDED = 'superseded';

    public const CANCELLED = 'cancelled';

    /** Statuses that still need work. */
    public const OPEN = [self::PENDING, self::PROCESSING];

    protected $fillable = [
        'generation_key',
        'source_id',
        'locale',
        'source_version',
        'memory_key',
        'status',
        'result',
        'result_origin',
        'force',
        'attempts',
        'lease_token',
        'lease_expires_at',
        'next_retry_at',
        'error',
        'error_category',
        'correlation_id',
        'usage',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'source_version' => 'integer',
            'force' => 'boolean',
            'attempts' => 'integer',
            'lease_expires_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'usage' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(TranslationSource::class, 'source_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }
}
