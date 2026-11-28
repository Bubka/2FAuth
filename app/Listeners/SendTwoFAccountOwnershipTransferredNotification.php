<?php

namespace App\Listeners;

use App\Events\TwoFAccountOwnershipTransferred;
use App\Listeners\Traits\HasLocalizedNotification;
use App\Notifications\TwoFAccountOwnershipTransferredFromNotification;
use App\Notifications\TwoFAccountOwnershipTransferredToNotification;

class SendTwoFAccountOwnershipTransferredNotification
{
    use HasLocalizedNotification;

    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(TwoFAccountOwnershipTransferred $event) : void
    {
        try {
            $event->previousOwner->notify(
                (new TwoFAccountOwnershipTransferredFromNotification($event->twofaccount, $event->twofaccount->user))
                    ->locale($this->userLocale($event->previousOwner))
            );
            $event->twofaccount->user->notify(
                (new TwoFAccountOwnershipTransferredToNotification($event->twofaccount, $event->previousOwner))
                    ->locale($this->userLocale($event->twofaccount->user))
            );
        } catch (\Throwable) {
            // Nothing to do here, LogNotificationListener will log error details
        }
    }
}
