<?php

namespace App\Listeners\Authentication;

use App\Extensions\WebauthnCredentialBroker;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Log;

class CancelWebauthnRecovery
{
    /**
     * A successful sign-in proves the owner of the account is around:
     * a recovery requested by email and still waiting is no more relevant.
     */
    public function handle(Login $event) : void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $broker = app(WebauthnCredentialBroker::class);

        if ($broker->pendingSince($event->user) !== null) {
            $broker->cancel($event->user);

            Log::notice(sprintf('Pending Webauthn recovery cancelled by the sign-in of user ID #%s', $event->user->id));
        }
    }
}
