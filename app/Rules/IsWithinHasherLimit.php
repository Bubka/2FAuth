<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IsWithinHasherLimit implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * Bcrypt silently ignores every byte past its limit, so a password that exceeds it
     * must be rejected instead of being truncated. Other hash drivers have no such limit.
     */
    public function validate(string $attribute, mixed $value, Closure $fail) : void
    {
        if (config('hashing.driver') !== 'bcrypt') {
            return;
        }

        $limit = config('hashing.bcrypt.limit');

        if ($limit && is_string($value) && strlen($value) > $limit) {
            $fail('validation.max.string')->translate(['max' => $limit]);
        }
    }
}
