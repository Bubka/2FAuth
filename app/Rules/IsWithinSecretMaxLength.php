<?php

namespace App\Rules;

use App\Models\TwoFAccount;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IsWithinSecretMaxLength implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail) : void
    {
        if (is_string($value) && strlen($value) > TwoFAccount::SECRET_MAX_LENGTH) {
            $fail('validation.max.string')->translate(['max' => TwoFAccount::SECRET_MAX_LENGTH]);
        }
    }
}
