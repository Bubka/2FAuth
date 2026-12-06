<?php

namespace App\Listeners;

use App\Models\EmailChangeRequest;
use Illuminate\Auth\Events\PasswordReset;

class DeleteEmailChangeRequest
{
    /**
     * A password reset means pending email change requests can no longer be trusted
     */
    public function handle(PasswordReset $event) : void
    {
        EmailChangeRequest::where('user_id', $event->user->getAuthIdentifier())->delete();
    }
}