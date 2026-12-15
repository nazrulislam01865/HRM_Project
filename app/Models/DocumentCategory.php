<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DocumentCategory extends Model
{
    use BelongsToCompany;

    /** Where a document type belongs in the employee's HR Documents tab. */
    public const STAGES = ['onboarding' => 'Onboarding', 'career' => 'Career & Promotions'];

    protected $fillable = ['company_id', 'name', 'stage', 'is_active'];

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

    /** onboarding | career for a category name; built-in names are guessed from their wording. */
    public static function stageFor(?string $name): string
    {
        $stages = once(fn () => static::pluck('stage', 'name')->all());

        return $stages[$name] ?? (preg_match('/promot|salary|revision|increment|transfer|appraisal|confirmation/i', (string) $name) ? 'career' : 'onboarding');
    }
}
