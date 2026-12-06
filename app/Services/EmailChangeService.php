<?php

namespace App\Services;

use App\Listeners\Traits\HasLocalizedNotification;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChangeRequested;
use App\Rules\ComplyWithEmailRestrictionPolicy;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class EmailChangeService
{
    use HasLocalizedNotification;
    
    /**
     * Store a pending change and send the confirmation link to the new address.
     * Any previous request, and its link, is discarded.
     */
    public function request(User $user, string $newEmail) : void
    {
        $token = Str::random(64);

        DB::transaction(function () use ($user, $newEmail, $token) {
            $user->emailChangeRequest()->delete();
            $user->emailChangeRequest()->create([
                'email' => $newEmail,
                'token' => hash('sha256', $token),
            ]);
        });

        $user->notify((new ConfirmEmailChange($newEmail, $token))->locale($this->userLocale($user)));

        Log::info(sprintf('Email change requested by user ID #%s', $user->id));
    }

    /**
     * Warn the current address. A failure must not break the request.
     */
    public function warnCurrentAddress(User $user, string $newEmail) : void
    {
        try {
            $user->notify((new EmailChangeRequested($newEmail))->locale($this->userLocale($user)));
        } catch (Throwable $e) {
            Log::warning($e->getMessage());
        }
    }

    /**
     * Apply the pending change if the token is valid
     */
    public function confirm(User $user, string $token) : bool
    {
        return DB::transaction(function () use ($user, $token) {
            $pending = $user->emailChangeRequest()->lockForUpdate()->first();

            if (! $pending || ! $pending->accepts($token)) {
                return false;
            }

            // The situation may have changed since the request was made
            Validator::validate(
                ['email' => $pending->email],
                ['email' => [
                    Rule::unique('users')->ignore($user->id),
                    new ComplyWithEmailRestrictionPolicy
                ],
            ]);

            $this->replace($user, $pending->email, now());

            return true;
        });
    }

    /**
     * Replace the email address of the user
     */
    public function replace(User $user, string $email, ?DateTimeInterface $verifiedAt) : void
    {
        // These tokens are keyed by the current address: delete them before it changes
        Password::broker()->deleteToken($user);
        Password::broker('webauthn')->deleteToken($user);

        $user->forceFill([
            'email' => $email,
            'email_verified_at' => $verifiedAt
        ])->save();

        $user->emailChangeRequest()->delete();

        Log::info(sprintf('Email address of user ID #%s replaced', $user->id));
    }
}
