<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class DBSeed implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_bool($value)) {
            return;
        }

        if (! is_string($value) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_\x5C]*$/', $value)) {
            $fail('The DB seed value must be true, false, or a seeder class name.');
        }
    }
}
