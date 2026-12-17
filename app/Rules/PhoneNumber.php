<?php

namespace App\Rules;

use App\Livewire\ProfileEdit;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An international phone number as the phone picker saves it: +<country code><number>, 7–15 digits. */
class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && $value !== '' && ! preg_match(ProfileEdit::PHONE_PATTERN, (string) $value)) {
            $fail('Choose the country code, then enter the :attribute without the leading 0 (for example 1712345678).');
        }
    }
}
