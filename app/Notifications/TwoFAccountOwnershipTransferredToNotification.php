<?php

namespace App\Notifications;

use App\Helpers\Helpers;
use App\Models\TwoFAccount;
use App\Models\User;
use App\Notifications\Traits\RendersTwoFAccount;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TwoFAccountOwnershipTransferredToNotification extends Notification
{
    use RendersTwoFAccount;

    protected TwoFAccount $twofaccount;

    protected User $previousOwner;

    /**
     * TwoFAccountOwnershipTransferredToNotification constructor.
     */
    public function __construct(TwoFAccount $twofaccount, User $previousOwner)
    {
        $this->twofaccount   = $twofaccount;
        $this->previousOwner = $previousOwner;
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
     * Build the mail representation of the notification for the new owner of the 2FA account.
     */
    public function toMail(mixed $notifiable) : MailMessage
    {
        return (new MailMessage)
            ->subject(__('message.notifications.twofaccount_ownership_transferred_to.subject'))
            ->greeting(__('message.notifications.hello_user', ['username' => $notifiable->name]))
            ->line(__('message.notifications.twofaccount_ownership_transferred_to.resume', [
                'actor'       => $this->previousOwner->name,
                'twofaccount' => $this->twoFAccountLabel(),
            ]))
            ->line(__('message.notifications.twofaccount_ownership_transferred_to.check_shares'))
            ->action(__('link.go_to_2fauth_host'), Helpers::appUrl());
    }
}
