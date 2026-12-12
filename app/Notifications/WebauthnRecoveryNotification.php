<?php

namespace App\Notifications;

use App\Extensions\WebauthnCredentialBroker;
use App\Helpers\Helpers;
use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;

class WebauthnRecoveryNotification extends Notification
{
    /**
     * Token for account recovery.
     */
    protected string $token;

    // /**
    //  * The callback that should be used to create the reset password URL.
    //  *
    //  * @var \Closure|null
    //  */
    // protected static ?Closure $createUrlCallback;

    // /**
    //  * The callback that should be used to build the mail message.
    //  *
    //  * @var \Closure|null
    //  */
    // protected static ?Closure $toMailCallback;

    /**
     * AccountRecoveryNotification constructor.
     */
    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(mixed $notifiable) : MailMessage
    {
        // if (static::$toMailCallback) {
        //     return call_user_func(static::$toMailCallback, $notifiable, $this->token);
        // }

        // if (static::$createUrlCallback) {
        //     $url = call_user_func(static::$createUrlCallback, $notifiable, $this->token);
        // } else {
        // Rooted on APP_URL so a forged Host header cannot poison the link.
        $url = Helpers::appUrl(route(
            'webauthn.recover',
            [
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ],
            false
        ));
        // }

        $availableAt = app(WebauthnCredentialBroker::class)->availableAt($notifiable)
            ?? now()->addHours((int) config('2fauth.webauthnRecovery.delayHours'));
        $expiresAt   = $availableAt->copy()->addHours((int) config('2fauth.webauthnRecovery.windowHours'));
        $timezone    = $notifiable->preferences['timezone'] ?? config('app.timezone');
        $cancelUrl   = Helpers::appUrl(route(
            'webauthn.recover.cancel',
            [
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ],
            false
        ));

        $mail = (new MailMessage)
            ->subject(Lang::get('Account Recovery Notification'))
            ->line(Lang::get('You are receiving this email because we received an account recovery request for your account.'));

        if ((int) config('2fauth.webauthnRecovery.delayHours') > 0) {
            $mail->line(Lang::get('message.notifications.webauthn_recovery.delay', [
                'date' => $availableAt->copy()->timezone($timezone)->isoFormat('LLLL (z)'),
            ]));
        }

        return $mail
            ->action(Lang::get('Recover Account'), $url)
            ->line(Lang::get('message.notifications.webauthn_recovery.expires', [
                'date' => $expiresAt->copy()->timezone($timezone)->isoFormat('LLLL (z)'),
            ]))
            ->line(Lang::get('If you did not request an account recovery, no further action is required.'))
            ->line(Lang::get('message.notifications.webauthn_recovery.cancel', ['url' => $cancelUrl]));
    }
}
