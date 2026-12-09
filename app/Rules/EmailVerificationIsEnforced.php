<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Prevents an option from being enabled while the email verification is not enforced.
 * Disabling the option is always allowed.
 */
class EmailVerificationIsEnforced implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail) : void
    {
        if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && ! User::isEmailVerificationEnforced()) {
            $fail('validation.EmailVerificationIsEnforced')->translate();
        }
    }
}
