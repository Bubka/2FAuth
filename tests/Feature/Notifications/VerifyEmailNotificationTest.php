<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * VerifyEmailNotificationTest test class
 */
#[CoversClass(VerifyEmail::class)]
class VerifyEmailNotificationTest extends FeatureTestCase
{
    #[Test]
    public function test_it_renders_to_email()
    {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail)->toMail($user)->render();

        $this->assertStringContainsString(__('message.notifications.verify_email.reason'), $mail);
        $this->assertStringContainsString(__('message.notifications.verify_email.action'), $mail);
    }

    #[Test]
    public function test_a_locale_missing_the_strings_renders_the_fallback_text_and_never_the_raw_keys()
    {
        $user = User::factory()->unverified()->create();

        app()->setLocale('fr');

        $rendered = (new VerifyEmail)->toMail($user)->render();

        $this->assertStringNotContainsString('message.notifications.', $rendered);
        $this->assertStringContainsString(trans('message.notifications.verify_email.reason', [], 'en'), $rendered);
    }

    #[Test]
    public function test_link_is_a_signed_url_bound_to_the_user_and_its_address()
    {
        $user = User::factory()->unverified()->create();

        $url = (new VerifyEmail)->toMail($user)->actionUrl;

        $this->assertStringContainsString('/user/email/verify/' . $user->id . '/' . sha1($user->email), $url);
        $this->assertTrue(URL::hasValidSignature(request()->create($url), false));
    }

    #[Test]
    public function test_link_ignores_forged_host_header()
    {
        $user = User::factory()->unverified()->create();
        config(['app.url' => EmailVerificationTestData::LOCALHOST_APP_URL]);

        $this->app['request']->headers->set('Host', EmailVerificationTestData::FORGED_HOST);

        $url = (new VerifyEmail)->toMail($user)->actionUrl;

        $this->assertStringNotContainsString(EmailVerificationTestData::FORGED_HOST, $url);
        $this->assertStringStartsWith(EmailVerificationTestData::LOCALHOST_APP_URL . '/user/email/verify/', $url);
    }

    #[Test]
    public function test_building_the_link_does_not_alter_the_url_generation_of_the_app()
    {
        $user = User::factory()->unverified()->create();
        config(['app.url' => EmailVerificationTestData::LOCALHOST_APP_URL]);
        $before = url('/foo');

        (new VerifyEmail)->toMail($user);

        $this->assertSame($before, url('/foo'));
    }
}
