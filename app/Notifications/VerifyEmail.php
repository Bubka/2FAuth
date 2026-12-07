<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\URL;

class VerifyEmail extends BaseVerifyEmail
{
    /**
     * Get the verification URL for the given notifiable.
     * The signed URL is rooted on APP_URL, never on the request Host header.
     *
     * @param  mixed  $notifiable
     * @return string
     */
    protected function verificationUrl($notifiable)
    {
        $appUrl = (string) config('app.url');

        URL::forceRootUrl($appUrl);
        URL::forceScheme(parse_url($appUrl, PHP_URL_SCHEME) ?: null);

        try {
            return parent::verificationUrl($notifiable);
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }

    /**
     * Get the verify email notification mail message for the given URL.
     *
     * @param  string  $url
     * @return MailMessage
     */
    protected function buildMailMessage($url)
    {
        return (new MailMessage)
            ->subject(Lang::get('message.notifications.verify_email.subject'))
            ->line(Lang::get('message.notifications.verify_email.reason'))
            ->action(Lang::get('message.notifications.verify_email.action'), $url)
            ->line(Lang::get('message.notifications.verify_email.expire_in_x_minutes', ['count' => config('auth.verification.expire', 60)]))
            ->line(Lang::get('message.notifications.verify_email.no_action_required'));
    }
}
