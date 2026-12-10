<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;

class RevokePersonalAccessTokens
{
    /**
     * A password reset is a recovery: the personal access tokens issued before
     * it may have been copied by whoever compromised the account.
     */
    public function handle(PasswordReset $event) : void
    {
        if ($event->user instanceof User) {
            $event->user->revokePersonalAccessTokens();
        }
    }
}
