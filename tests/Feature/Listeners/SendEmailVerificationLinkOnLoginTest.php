<?php

namespace Tests\Feature\Listeners;

use App\Listeners\Authentication\SendEmailVerificationLinkOnLogin;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(SendEmailVerificationLinkOnLogin::class)]
class SendEmailVerificationLinkOnLoginTest extends FeatureTestCase
{
    private User $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->enforceEmailVerification();
        $this->user = User::factory()->unverified()->create();
    }

    private function signIn(User $user, string $password = UserFactory::USER_PASSWORD) : \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json('POST', '/user/login', ['email' => $user->email, 'password' => $password]);
    }

    #[Test]
    public function test_unverified_user_gets_a_verification_link_when_signing_in()
    {
        Notification::fake();

        $this->signIn($this->user)->assertOk();

        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
    }

    #[Test]
    public function test_link_is_sent_once_during_the_cooldown()
    {
        Notification::fake();

        $this->signIn($this->user)->assertOk();
        $this->signIn($this->user)->assertOk();
        $this->travel(User::VERIFICATION_LINK_COOLDOWN_MINUTES - 1)->minutes();
        $this->signIn($this->user)->assertOk();

        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
    }

    #[Test]
    public function test_a_new_link_is_sent_once_the_cooldown_is_over()
    {
        Notification::fake();

        $this->signIn($this->user)->assertOk();
        $this->travel(User::VERIFICATION_LINK_COOLDOWN_MINUTES + 1)->minutes();
        $this->signIn($this->user)->assertOk();

        Notification::assertSentToTimes($this->user, VerifyEmail::class, 2);
    }

    #[Test]
    public function test_a_link_sent_for_another_reason_holds_back_the_automatic_one()
    {
        Notification::fake();
        // e.g. at registration or when the user asked for a new link
        $this->user->sendEmailVerificationNotification();

        $this->signIn($this->user)->assertOk();

        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
    }

    #[Test]
    public function test_nothing_is_sent_to_a_verified_user()
    {
        Notification::fake();
        $verified = User::factory()->create();

        $this->signIn($verified)->assertOk();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_nothing_is_sent_to_an_sso_user()
    {
        Notification::fake();
        $sso = User::factory()->ssoUser()->unverified()->create();

        // An SSO sign-in does not go through the login route: the event is dispatched directly
        event(new Login('web-guard', $sso, false));
        app(DeferredCallbackCollection::class)->invoke();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_the_link_is_sent_after_the_event_has_been_handled()
    {
        Notification::fake();

        event(new Login('web-guard', $this->user, false));
        Notification::assertNothingSent();

        app(DeferredCallbackCollection::class)->invoke();
        Notification::assertSentTo($this->user, VerifyEmail::class);
    }

    #[Test]
    public function test_nothing_is_sent_when_the_verification_is_not_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification(false);

        $this->signIn($this->user)->assertOk();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_nothing_is_sent_when_the_sign_in_fails()
    {
        Notification::fake();

        $this->signIn($this->user, 'wrong-password')->assertUnauthorized();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_a_failure_of_the_mail_delivery_does_not_break_the_sign_in_and_is_not_held_back()
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->signIn($this->user)->assertOk();

        // Nothing has been sent: the next sign-in must try again
        $this->assertFalse(Cache::has('verification-link-sent:' . $this->user->id));
    }

    #[Test]
    public function test_the_link_goes_to_the_address_of_the_account()
    {
        Notification::fake();

        $this->signIn($this->user)->assertOk();

        Notification::assertSentTo($this->user, VerifyEmail::class, function (VerifyEmail $notification, array $channels, User $notifiable) {
            return $notifiable->routeNotificationFor('mail', $notification) === $this->user->email;
        });
    }
}
