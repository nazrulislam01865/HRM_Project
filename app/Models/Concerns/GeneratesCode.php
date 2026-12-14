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
            if (filled($model->code)) {
                return;
            }

            $prefix = $model->codePrefix.'-';
            $number = static::withoutGlobalScopes()
                ->where('company_id', $model->company_id)
                ->where('code', 'like', $prefix.'%')
                ->count() + 1;

            // Skip any number already taken (e.g. after a record was deleted).
            while (static::withoutGlobalScopes()
                ->where('company_id', $model->company_id)
                ->where('code', $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT))
                ->exists()) {
                $number++;
            }

            $model->code = $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
        });
    }
}
