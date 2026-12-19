<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The published Bangla or Chinese copy of one English field. */
class Translation extends Model
{
    protected $fillable = [
        'source_id',
        'locale',
        'value',
        'source_hash',
        'source_version',
        'source_text',
        'revision',
        'origin',
        'updated_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'source_version' => 'integer',
            'revision' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(TranslationSource::class, 'source_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(TranslationRevision::class)->orderByDesc('revision');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo((string) config('auth.providers.users.model', 'App\Models\User'), 'updated_by');
    }

    /** True when it was written for the English that is on the site now. */
    public function isCurrentFor(TranslationSource $source): bool
    {
        return $this->source_hash === $source->source_hash;
    }
}
