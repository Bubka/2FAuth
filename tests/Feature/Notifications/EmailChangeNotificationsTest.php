<?php

namespace Tests\Feature\Notifications;

use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChangeRequested;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * EmailChangeNotificationsTest test class
 */
#[CoversClass(ConfirmEmailChange::class)]
#[CoversClass(EmailChangeRequested::class)]
class EmailChangeNotificationsTest extends FeatureTestCase
{
    #[Test]
    public function test_confirmation_link_carries_the_token_and_ignores_forged_host_header()
    {
        $user = User::factory()->create();
        config(['app.url' => EmailVerificationTestData::LOCALHOST_APP_URL]);
        $this->app['request']->headers->set('Host', EmailVerificationTestData::FORGED_HOST);

        $mail = (new ConfirmEmailChange(EmailVerificationTestData::NEW_EMAIL, EmailVerificationTestData::TOKEN))->toMail($user)->render();

        $this->assertStringNotContainsString(EmailVerificationTestData::FORGED_HOST, $mail);
        $this->assertStringContainsString(EmailVerificationTestData::LOCALHOST_APP_URL . '/user/email-change/confirm?token=' . EmailVerificationTestData::TOKEN, $mail);
    }

    #[Test]
    public function test_confirmation_mail_mentions_the_link_lifetime()
    {
        $user = User::factory()->create();

        $mail = (new ConfirmEmailChange(EmailVerificationTestData::NEW_EMAIL, EmailVerificationTestData::TOKEN))->toMail($user)->render();

        $this->assertStringContainsString(__('message.notifications.confirm_email_change.expire_in_x_minutes', ['count' => EmailChangeRequest::EXPIRE_MINUTES]), $mail);
    }

    #[Test]
    public function test_warning_mail_mentions_the_new_address_and_not_any_link()
    {
        $user = User::factory()->create();

        $mail = (new EmailChangeRequested(EmailVerificationTestData::NEW_EMAIL))->toMail($user)->render();

        $this->assertStringContainsString(EmailVerificationTestData::NEW_EMAIL, $mail);
        $this->assertStringNotContainsString('token=', $mail);
    }

    #[Test]
    public function test_a_locale_missing_the_strings_renders_the_fallback_text_and_never_the_raw_keys()
    {
        $user = User::factory()->create();
        app()->setLocale('fr');

        $confirmation = (new ConfirmEmailChange(EmailVerificationTestData::NEW_EMAIL, EmailVerificationTestData::TOKEN))->toMail($user)->render();
        $warning      = (new EmailChangeRequested(EmailVerificationTestData::NEW_EMAIL))->toMail($user)->render();

        $this->assertStringNotContainsString('message.notifications.', $confirmation);
        $this->assertStringNotContainsString('message.notifications.', $warning);
    }

    #[Test]
    public function test_notifications_are_sent_by_mail_only()
    {
        $user = User::factory()->create();

        $this->assertSame(['mail'], (new ConfirmEmailChange(EmailVerificationTestData::NEW_EMAIL, EmailVerificationTestData::TOKEN))->via($user));
        $this->assertSame(['mail'], (new EmailChangeRequested(EmailVerificationTestData::NEW_EMAIL))->via($user));
    }
}
