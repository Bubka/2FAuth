<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WebauthnRecoveryCodeUsedNotification extends Notification
{
    /**
     * The number of recovery codes the user can still use.
     */
    protected int $remaining;

    public function __construct(int $remaining)
    {
        $this->remaining = $remaining;
    }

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
            ->subject(__('message.notifications.webauthn_recovery_code_used.subject'))
            ->line(__('message.notifications.webauthn_recovery_code_used.body'))
            ->line(__('message.notifications.webauthn_recovery_code_used.remaining', ['count' => $this->remaining]))
            ->line(__('message.notifications.webauthn_recovery_code_used.warning'));
    }
}
