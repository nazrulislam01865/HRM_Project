<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved translation of one exact English text, reused instead of paying again. */
class TranslationMemory extends Model
{
    protected $table = 'translation_memory';

    protected $fillable = [
        'memory_key',
        'source_text',
        'source_hash',
        'source_locale',
        'target_locale',
        'context_key',
        'format',
        'value',
        'provider',
        'model',
        'reusable',
        'origin',
        'provenance',
        'hit_count',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'reusable' => 'boolean',
            'provenance' => 'array',
            'hit_count' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }
}
