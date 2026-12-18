<?php

namespace App\Listeners\Authentication;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendEmailVerificationLinkOnLogin
{
    /**
     * Send a verification link to a user who signs in with an address that is not verified yet.
     *
     * Only an authenticated user triggers it, the link always goes to the address of the account, and
     * the cooldown shared with the other sendings limits it to one link per delay. The sending is done
     * after the response so the sign-in is not slowed down, and a failure never breaks it.
     */
    public function handle(Login $event) : void
    {
        $user = $event->user;

        if (! $user instanceof User || ! $user->requiresEmailVerification() || $user->hasVerifiedEmail()) {
            return;
        }

        defer(function () use ($user) {
            try {
                $user->sendEmailVerificationNotificationUnlessRecent();
            } catch (Throwable $e) {
                Log::error($e->getMessage());
            }
        });
    }
}
