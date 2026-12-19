<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A word the translator must copy exactly as written (never translated). */
class TranslationGlossaryTerm extends Model
{
    protected $fillable = ['term', 'note', 'created_by'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo((string) config('auth.providers.users.model', 'App\Models\User'), 'created_by');
    }
}
