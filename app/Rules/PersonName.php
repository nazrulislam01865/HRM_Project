<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A person's name: letters (any script) and spaces, plus the hyphen, apostrophe
 * and full stop found in real names (Anne-Marie, O'Brien, Md.). No digits or
 * other symbols.
 */
class PersonName implements ValidationRule
{
    public const PATTERN = "/^\\p{L}[\\p{L}\\p{M} .'\\-]*$/u";

    public static function passes(string $value): bool
    {
        return (bool) preg_match(self::PATTERN, trim($value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) !== '' && ! self::passes($value)) {
            $fail('The :attribute may only contain letters, spaces, hyphens (-), apostrophes (\') and full stops (.). Numbers and other symbols are not allowed.');
        }
    }
}
