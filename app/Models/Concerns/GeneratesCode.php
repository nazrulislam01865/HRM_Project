<?php

namespace App\Models\Concerns;

/**
 * Gives a new record a code such as DEP-004 or GR-002, one sequence per company.
 * Models using this trait must define `protected string $codePrefix`.
 */
trait GeneratesCode
{
    protected static function bootGeneratesCode(): void
    {
        static::creating(function ($model) {
            if (blank($model->code)) {
                $model->code = static::suggestCode((int) $model->company_id);
            }
        });
    }

    /** The next unused code for a company, for example DEP-004. */
    public static function suggestCode(?int $companyId = null): string
    {
        $companyId ??= auth()->user()?->company_id;
        $prefix = (new static)->codePrefix.'-';

        $number = static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('code', 'like', $prefix.'%')
            ->count() + 1;

        // Skip any number already taken (for example after a record was deleted).
        while (static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('code', $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT))
            ->exists()) {
            $number++;
        }

        return $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }
}
