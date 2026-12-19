<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Model;

/** One row of the translator choices made in the admin (see the migration). The key is encrypted. */
class TranslatorSetting extends Model
{
    public const PRIMARY = 'primary';

    public const FALLBACK = 'fallback';

    protected $fillable = ['slot', 'enabled', 'service', 'name', 'api_url', 'model', 'api_key'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'api_key' => 'encrypted',
        ];
    }

    public static function slot(string $slot): self
    {
        return self::query()->firstOrNew(['slot' => $slot]);
    }
}
