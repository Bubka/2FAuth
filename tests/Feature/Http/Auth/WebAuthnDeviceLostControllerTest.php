<?php

namespace Tests\Feature\Http\Auth;

use Tests\Data\WebauthnRecoveryTestData;
use Illuminate\Support\Facades\DB;
use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Auth\WebAuthnDeviceLostController;
use App\Http\Requests\WebauthnDeviceLostRequest;
use App\Models\User;
use App\Notifications\WebauthnRecoveryNotification;
use App\Providers\AuthServiceProvider;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * WebAuthnDeviceLostControllerTest test class
 */
#[CoversMethod(User::class, 'sendWebauthnRecoveryNotification')]
#[CoversClass(WebAuthnDeviceLostController::class)]
#[CoversClass(WebauthnRecoveryNotification::class)]
#[CoversClass(WebauthnCredentialBroker::class)]
#[CoversClass(WebauthnDeviceLostRequest::class)]
#[CoversClass(AuthServiceProvider::class)]
class WebAuthnDeviceLostControllerTest extends FeatureTestCase
{
    /**
     * @var \App\Models\User
     */
    protected $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();
    }

    #[Test]
    public function test_send_recovery_email_sends_notification_on_success()
    {
        Notification::fake();

        $response = $this->json('POST', '/webauthn/lost', [
            'email' => $this->user->email,
        ]);

        Notification::assertSentTo($this->user, WebauthnRecoveryNotification::class);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
            ]);

        $this->assertDatabaseHas(config('auth.passwords.webauthn.table'), [
            'email' => $this->user->email,
        ]);
    }

    #[Test]
    public function test_send_recovery_email_sends_nothing_to_sso_account()
    {
        Notification::fake();

        $sso = User::factory()->ssoUser()->create();

        $this->json('POST', '/webauthn/lost', ['email' => $sso->email])
            ->assertStatus(200);

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_send_recovery_email_returns_same_response_for_unknown_email()
    {
        Notification::fake();

        $known = $this->json('POST', '/webauthn/lost', [
            'email' => $this->user->email,
        ]);

        $unknown = $this->json('POST', '/webauthn/lost', [
            'email' => 'bad@email.com',
        ]);

        $unknown->assertStatus(200);
        $this->assertSame($known->getContent(), $unknown->getContent());
        Notification::assertSentTimes(WebauthnRecoveryNotification::class, 1);

        $this->assertDatabaseMissing(config('auth.passwords.webauthn.table'), [
            'email' => 'bad@email.com',
        ]);
    }

    #[Test]
    public function test_send_recovery_email_does_not_send_anything_to_invalid_email()
    {
        Notification::fake();

        $response = $this->json('POST', '/webauthn/lost', [
            'email' => 'not-an-email',
        ]);

        Notification::assertNothingSent();

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'email',
            ]);
    }

    #[Test]
    public function test_send_recovery_email_when_throttled_returns_same_response()
    {
        Notification::fake();

        $first = $this->json('POST', '/webauthn/lost', [
            'email' => $this->user->email,
        ]);

        $first->assertStatus(200)
            ->assertJsonStructure([
                'message',
            ]);

        $this->assertDatabaseHas(config('auth.passwords.webauthn.table'), [
            'email' => $this->user->email,
        ]);

        $second = $this->json('POST', '/webauthn/lost', [
            'email' => $this->user->email,
        ]);

        $second->assertStatus(200);
        $this->assertSame($first->getContent(), $second->getContent());
        Notification::assertSentTimes(WebauthnRecoveryNotification::class, 1);
    }

    #[Test]
    public function test_error_if_no_broker_is_set()
    {
        $this->app['config']->set('auth.passwords.webauthn', null);

        $this->json('POST', '/webauthn/lost', [
            'email' => $this->user->email,
        ])
            ->assertStatus(500);
    }

    #[Test]
    public function test_send_recovery_email_sends_nothing_to_an_unverified_email_when_verification_is_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $unverified = User::factory()->unverified()->create();
        $unverified['preferences->useWebauthnOnly'] = true;
        $unverified->save();

        $this->json('POST', '/webauthn/lost', ['email' => $unverified->email])->assertStatus(200);

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_send_recovery_email_sends_to_an_unverified_email_when_verification_is_not_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification(false);

        $unverified = User::factory()->unverified()->create();
        $unverified['preferences->useWebauthnOnly'] = true;
        $unverified->save();

        $this->json('POST', '/webauthn/lost', ['email' => $unverified->email])->assertStatus(200);

        Notification::assertSentTo($unverified, WebauthnRecoveryNotification::class);
    }

    #[Test]
    public function test_a_new_request_does_not_restart_the_waiting_period_of_a_pending_recovery()
    {
        Notification::fake();
        config(['2fauth.webauthnRecovery.delayHours' => WebauthnRecoveryTestData::DELAY_HOURS]);

        $this->json('POST', '/webauthn/lost', ['email' => $this->user->email])->assertStatus(200);
        $firstRequestAt = now()->toDateTimeString();

        $this->travel(2)->minutes();
        $this->json('POST', '/webauthn/lost', ['email' => $this->user->email])->assertStatus(200);

        Notification::assertSentToTimes($this->user, WebauthnRecoveryNotification::class, 2);
        $this->assertSame($firstRequestAt, DB::table(config('auth.passwords.webauthn.table'))->where('email', $this->user->email)->value('created_at'));
    }

    #[Test]
    public function test_recovery_links_are_throttled_per_account()
    {
        Notification::fake();

        $this->json('POST', '/webauthn/lost', ['email' => $this->user->email])->assertStatus(200);
        $this->json('POST', '/webauthn/lost', ['email' => $this->user->email])->assertStatus(200);

        Notification::assertSentToTimes($this->user, WebauthnRecoveryNotification::class, 1);
    }

    #[Test]
    public function test_send_recovery_email_sends_nothing_to_an_account_not_restricted_to_security_devices()
    {
        Notification::fake();

        $this->user['preferences->useWebauthnOnly'] = false;
        $this->user->save();

        $this->json('POST', '/webauthn/lost', ['email' => $this->user->email])->assertStatus(200);

        Notification::assertNothingSent();
        $this->assertDatabaseMissing(config('auth.passwords.webauthn.table'), ['email' => $this->user->email]);
    }
}
