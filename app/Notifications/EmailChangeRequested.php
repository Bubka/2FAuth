<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailChangeRequested extends Notification
{
    private readonly string $newEmail;

    public function __construct(string $newEmail)
    {
        $this->newEmail = $newEmail;
    }

    /**
     * Get the notification's channels.
     */
    public function via(mixed $notifiable) : array
    {
        return ['mail'];
    }
    
    /**
     * Build the mail representation of the notification.
     */
    public function toMail(mixed $notifiable) : MailMessage
    {
        return (new MailMessage)
            ->subject(__('message.notifications.email_change_requested.subject'))
            ->line(__('message.notifications.email_change_requested.reason', ['email' => $this->newEmail]))
            ->line(__('message.notifications.email_change_requested.not_you'));
    }
}
