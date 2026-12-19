<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One English field registered for translation (spec: translation_sources). */
class TranslationSource extends Model
{
    protected $fillable = [
        'source_type',
        'source_key',
        'field',
        'source_text',
        'source_hash',
        'source_version',
        'context_key',
        'content_format',
        'active',
        'group_key',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'source_version' => 'integer',
        ];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(Translation::class, 'source_id');
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(TranslationSuggestion::class, 'source_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(TranslationRequest::class, 'source_id');
    }
}
