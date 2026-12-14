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
use Illuminate\Validation\ValidationException;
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
     *
     * @throws ValidationException when the new address cannot be used anymore. If another account took it
     *                             in the meantime the request is cancelled, as it could never succeed.
     */
    public function confirm(User $user, string $token) : bool
    {
        $isAddressTaken = false;

        $confirmed = DB::transaction(function () use ($user, $token, &$isAddressTaken) {
            $pending = $user->emailChangeRequest()->lockForUpdate()->first();

            if (! $pending || ! $pending->accepts($token)) {
                return false;
            }

            // The situation may have changed since the request was made
            if (User::where('email', $pending->email)->where('id', '!=', $user->id)->exists()) {
                $pending->delete();
                $isAddressTaken = true;

                return false;
            }

            Validator::validate(
                ['email' => $pending->email],
                ['email' => [new ComplyWithEmailRestrictionPolicy]]
            );

            $this->replace($user, $pending->email, now());

            return true;
        });

        // Thrown once the transaction is committed, otherwise the cancellation of the request would be rolled back
        if ($isAddressTaken) {
            Log::info(sprintf('Email change request of user ID #%s cancelled: the address has been taken', $user->id));

            throw ValidationException::withMessages(['email' => [__('error.email_change_address_taken')]]);
        }

        return $confirmed;
    }

    /**
     * Store the current address of the user in lowercase, the only difference with the stored one being the case.
     *
     * The mailbox is the same, so the verification state and any pending email change are left untouched.
     */
    public function normalizeCase(User $user) : void
    {
        $this->deleteTokensKeyedByCurrentAddress($user);

        $user->forceFill(['email' => $user->email])->save();

        Log::info(sprintf('Email address of user ID #%s normalized', $user->id));
    }

    /**
     * Replace the email address of the user
     */
    public function replace(User $user, string $email, ?DateTimeInterface $verifiedAt) : void
    {
        $this->deleteTokensKeyedByCurrentAddress($user);

        $user->forceFill([
            'email' => $email,
            'email_verified_at' => $verifiedAt
        ])->save();

        $user->emailChangeRequest()->delete();

        Log::info(sprintf('Email address of user ID #%s replaced', $user->id));
    }

    /**
     * Delete the password reset and WebAuthn recovery tokens of the user.
     *
     * These tokens are keyed by the current address: they must be deleted before it changes.
     */
    private function deleteTokensKeyedByCurrentAddress(User $user) : void
    {
        Password::broker()->deleteToken($user);
        Password::broker('webauthn')->deleteToken($user);
    }
}
