<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Letters of any language plus the signs used in real names (Siti Nur'Ain, Ravi a/l Kumar, Lee @ Ali). */
class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !preg_match("/^\\p{L}[\\p{L}\\p{M} .'’@\\/-]{1,79}$/Du", $value)) {
            $fail("The :attribute must be 2 to 80 letters. Spaces and . ' @ / - are allowed.");
        }
    }
}
