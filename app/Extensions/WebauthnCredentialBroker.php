<?php

namespace App\Extensions;

use App\Models\User;
use App\Models\WebAuthnAuthenticatable;
use Closure;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class WebauthnCredentialBroker extends PasswordBroker
{
    /**
     * Send a password reset link to a user.
     */
    public function sendResetLink(#[\SensitiveParameter] array $credentials, ?Closure $callback = null) : string
    {
        return $this->timebox->call(function () use ($credentials, $callback) {
            $user = $this->getUser($credentials);

            if (is_null($user) || ! $user instanceof WebAuthnAuthenticatable) {
                return static::INVALID_USER;
            }

            // The recovery by email, slowed down by a security delay, is only meant to unblock an account restricted
            // to security devices: any other account can sign in using its password (or reset it)
            if ($user instanceof User && ($user->isPasswordUsageForbidden() || ! $user->usesWebauthnOnly() || ! $user->isEmailVerificationSatisfied())) {
                return static::INVALID_USER;
            }

            $throttleKey = 'webauthn-recovery-link:' . sha1(strtolower($user->getEmailForPasswordReset()));

            if (! RateLimiter::attempt($throttleKey, 1, static fn () => true, (int) config('auth.passwords.webauthn.throttle'))) {
                return static::RESET_THROTTLED;
            }

            // A new link must not restart the waiting period of a recovery already pending,
            // otherwise anyone knowing the address could postpone the recovery of the owner forever.
            $pendingSince = $this->pendingSince($user);
            $token        = $this->tokens->create($user);

            if ($pendingSince) {
                $this->recoveryTable()->where('email', $user->getEmailForPasswordReset())->update(['created_at' => $pendingSince]);
            }

            if ($callback) {
                $callback($user, $token); // @codeCoverageIgnore
            } else {
                $user->sendWebauthnRecoveryNotification($token);
            }

            Log::notice(sprintf('Webauthn recovery email sent to user ID #%s', $user->id)); /** @phpstan-ignore-line */

            return static::RESET_LINK_SENT;
        }, $this->timeboxDuration);
    }

    /**
     * Reset the password for the given token.
     *
     * @return CanResetPassword|string
     */
    public function reset(#[\SensitiveParameter] array $credentials, Closure $callback)
    {
        $user = $this->validateReset($credentials);

        if (! $user instanceof CanResetPasswordContract || ! $user instanceof WebAuthnAuthenticatable) {
            return $user;
        }

        $callback($user);

        $this->tokens->delete($user);

        return static::PASSWORD_RESET;
    }

    /**
     * Get the moment from which the pending recovery link of the user can be used.
     * Null when no unexpired recovery is pending.
     */
    public function availableAt(CanResetPasswordContract $user) : ?Carbon
    {
        return $this->pendingSince($user)?->copy()->addHours((int) config('2fauth.webauthnRecovery.delayHours'));
    }

    /**
     * Get the moment the pending recovery of the user has been requested.
     * Null when no unexpired recovery is pending.
     */
    public function pendingSince(CanResetPasswordContract $user) : ?Carbon
    {
        $createdAt = $this->recoveryTable()->where('email', $user->getEmailForPasswordReset())->value('created_at');

        if (! $createdAt) {
            return null;
        }

        $createdAt = Carbon::parse($createdAt);
        $lifetime  = (int) config('2fauth.webauthnRecovery.delayHours') + (int) config('2fauth.webauthnRecovery.windowHours');

        return $createdAt->copy()->addHours($lifetime)->isFuture() ? $createdAt : null;
    }

    /**
     * Cancel the pending recovery of the user, if any.
     */
    public function cancel(CanResetPasswordContract $user) : void
    {
        $this->tokens->delete($user);
    }

    /**
     * @return \Illuminate\Database\Query\Builder
     */
    protected function recoveryTable()
    {
        return DB::table(config('auth.passwords.webauthn.table'));
    }
}
