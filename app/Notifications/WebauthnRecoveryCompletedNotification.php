<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WebauthnRecoveryCompletedNotification extends Notification
{
    /**
     * Get the notification's delivery channels.
     *
     * @return string[]
     */
    public function via(mixed $notifiable) : array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(mixed $notifiable) : MailMessage
    {
        return (new MailMessage)
            ->subject(__('message.notifications.webauthn_recovery_completed.subject'))
            ->line(__('message.notifications.webauthn_recovery_completed.body'))
            ->line(__('message.notifications.webauthn_recovery_completed.warning'));
    }
}
