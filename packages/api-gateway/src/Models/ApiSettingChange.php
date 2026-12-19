<?php

namespace Itqan\ApiGateway\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit trail of admin changes to an API's settings (standard item 24). */
class ApiSettingChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['integration_key', 'user_id', 'field', 'old_value', 'new_value'];

    public function user(): BelongsTo
    {
        return $this->belongsTo((string) config('auth.providers.users.model', 'App\Models\User'), 'user_id');
    }
}
