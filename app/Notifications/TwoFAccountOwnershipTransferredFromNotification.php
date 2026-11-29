<?php

namespace App\Notifications;

use App\Helpers\Helpers;
use App\Models\TwoFAccount;
use App\Models\User;
use App\Notifications\Traits\RendersTwoFAccount;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TwoFAccountOwnershipTransferredFromNotification extends Notification
{
    use RendersTwoFAccount;

    protected TwoFAccount $twofaccount;

    protected User $newOwner;

    /**
     * TwoFAccountOwnershipTransferredFromNotification constructor.
     */
    public function __construct(TwoFAccount $twofaccount, User $newOwner)
    {
        $this->twofaccount = $twofaccount;
        $this->newOwner    = $newOwner;
    }

    /**
     * Get the notification's channels.
     *
     * @return array<int, string>
     */
    public function via(mixed $notifiable) : array
    {
        return ['mail'];
    }

    /**
     * Build the mail representation of the notification for the previous owner of the 2FA account.
     */
    public function toMail(mixed $notifiable) : MailMessage
    {
        return (new MailMessage)
            ->subject(__('message.notifications.twofaccount_ownership_transferred_from.subject'))
            ->greeting(__('message.notifications.hello_user', ['username' => $notifiable->name]))
            ->line(__('message.notifications.twofaccount_ownership_transferred_from.resume', [
                'actor'       => $this->newOwner->name,
                'twofaccount' => $this->twoFAccountLabel(),
            ]))
            ->line(__('message.notifications.twofaccount_ownership_transferred_from.existing_shares'))
            ->line(__('message.notifications.twofaccount_ownership_transferred_from.not_from_me_alert'))
            ->action(__('link.go_to_2fauth_host'), Helpers::appUrl());
    }
}
