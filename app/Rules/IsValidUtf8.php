<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IsValidUtf8 implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail) : void
    {
        if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
            $fail('validation.regex')->translate();
        }
    }
}
