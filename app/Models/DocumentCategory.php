<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DocumentCategory extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Category names a company can pick from, falling back to the built-in list when none are set up. */
    public static function activeNames(): array
    {
        $names = static::where('is_active', true)->orderBy('name')->pluck('name')->all();

        return $names ?: HrDocument::CATEGORIES;
    }
}
