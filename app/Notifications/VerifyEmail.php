<?php

namespace App\Notifications;

use App\Helpers\Helpers;
use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\URL;

class VerifyEmail extends BaseVerifyEmail
{
    /**
     * Get the verification URL for the given notifiable.
     *
     * The signature covers the relative URL only: the host the SPA is served from may differ from
     * APP_URL (port, scheme, reverse proxy), and an absolute signature would then never validate.
     * The link is rooted on APP_URL, never on the request Host header.
     *
     * @param  mixed  $notifiable
     * @return string
     */
    protected function verificationUrl($notifiable)
    {
        return Helpers::appUrl(URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes(config('auth.verification.expire', 60)),
            [
                'id'   => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
            false
        ));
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
