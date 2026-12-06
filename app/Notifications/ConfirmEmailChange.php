<?php

namespace App\Notifications;

use App\Helpers\Helpers;
use App\Models\EmailChangeRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmEmailChange extends Notification
{
    public function __construct(
        public readonly string $newEmail,
        private readonly string $token
    ) {}
    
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
        // Rooted on APP_URL, like password reset links
        $url = Helpers::appUrl(route('user.email.confirm', ['token' => $this->token], false));

        return (new MailMessage)
            ->subject(__('message.notifications.confirm_email_change.subject'))
            ->line(__('message.notifications.confirm_email_change.reason'))
            ->action(__('message.notifications.confirm_email_change.action'), $url)
            ->line(__('message.notifications.confirm_email_change.expire_in_x_minutes', ['count' => EmailChangeRequest::EXPIRE_MINUTES]))
            ->line(__('message.notifications.confirm_email_change.no_action_required'));
    }
}
