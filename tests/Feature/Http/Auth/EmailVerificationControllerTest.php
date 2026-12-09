<?php

namespace Tests\Feature\Http\Auth;

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * EmailVerificationControllerTest test class
 */
#[CoversClass(EmailVerificationController::class)]
class EmailVerificationControllerTest extends FeatureTestCase
{
    private User $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->enforceEmailVerification();
        $this->user = User::factory()->unverified()->create();
    }

    /**
     * Build the verification link the same way the notification does
     */
    private function verificationUrl(User $user, ?string $hash = null) : string
    {
        $url = (new VerifyEmail)->toMail($user)->actionUrl;

        return $hash === null ? $url : str_replace(sha1($user->getEmailForVerification()), $hash, $url);
    }

    #[Test]
    public function test_send_notifies_an_unverified_user()
    {
        Notification::fake();

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertNoContent();

        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
    }

    #[Test]
    public function test_send_does_nothing_for_a_verified_user()
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertNoContent();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_send_does_nothing_when_verification_is_not_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification(false);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertNoContent();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_send_does_nothing_for_an_sso_account()
    {
        Notification::fake();
        $sso = User::factory()->ssoUser()->unverified()->create();

        $this->actingAs($sso, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertNoContent();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_send_returns_failed_dependency_when_the_mail_cannot_be_sent()
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertStatus(424)
            ->assertJsonStructure(['message']);
    }

    #[Test]
    public function test_send_is_rejected_in_demo_mode()
    {
        Notification::fake();
        config(['2fauth.config.isDemoApp' => true]);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertUnauthorized();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_send_requires_authentication()
    {
        $this->json('POST', '/user/email/verification-notification')->assertUnauthorized();
    }

    #[Test]
    public function test_send_is_throttled()
    {
        Notification::fake();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->user, 'web-guard')
                ->json('POST', '/user/email/verification-notification')
                ->assertNoContent();
        }

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email/verification-notification')
            ->assertStatus(429);
    }

    /**
     * Sign a verification URL for arbitrary values, as a valid signature does not imply a valid hash
     */
    private function signedUrl(int|string $id, string $hash) : string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $id, 'hash' => $hash], false);
    }

    #[Test]
    public function test_verification_link_verifies_the_email_without_any_session()
    {
        Event::fake([Verified::class]);

        $this->json('POST', $this->verificationUrl($this->user))->assertNoContent();

        $this->assertNotNull($this->user->fresh()->email_verified_at);
        $this->assertGuest();
        Event::assertDispatched(Verified::class);
    }

    #[Test]
    public function test_verification_link_is_idempotent_and_keeps_the_first_verification_date()
    {
        $this->json('POST', $this->verificationUrl($this->user))->assertNoContent();
        $verifiedAt = $this->user->fresh()->email_verified_at;

        $this->travel(5)->minutes();
        $this->json('POST', $this->verificationUrl($this->user))->assertNoContent();

        $this->assertTrue($verifiedAt->equalTo($this->user->fresh()->email_verified_at));
    }

    #[Test]
    public function test_verification_link_is_valid_for_an_authenticated_user_too()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', $this->verificationUrl($this->user))
            ->assertNoContent();

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_is_valid_when_app_url_carries_a_port()
    {
        config(['app.url' => 'http://localhost:80']);
        $link = $this->verificationUrl($this->user);

        $this->assertStringStartsWith('http://localhost:80/', $link);

        // The browser omits the default port: the host seen by the backend differs from APP_URL
        $this->json('POST', str_replace('localhost:80', 'localhost', $link))->assertNoContent();

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_is_valid_whatever_the_host_the_front_end_is_served_from()
    {
        config(['app.url' => EmailVerificationTestData::LOCALHOST_APP_URL]);
        $link = $this->verificationUrl($this->user);
        $path = parse_url($link, PHP_URL_PATH) . '?' . parse_url($link, PHP_URL_QUERY);

        $this->json('POST', 'http://127.0.0.1:8000' . str_replace('/subdir', '', $path))->assertNoContent();

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_with_an_unsigned_url_is_forbidden()
    {
        $this->json('POST', '/user/email/verify/' . $this->user->id . '/' . sha1($this->user->email))
            ->assertForbidden();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_with_a_tampered_signed_url_is_forbidden()
    {
        $other = User::factory()->unverified()->create();
        $url   = str_replace('/verify/' . $this->user->id . '/', '/verify/' . $other->id . '/', $this->verificationUrl($this->user));

        $this->json('POST', $url)->assertForbidden();

        $this->assertNull($this->user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_with_a_wrong_hash_is_forbidden()
    {
        $this->json('POST', $this->signedUrl($this->user->id, sha1(EmailVerificationTestData::OTHER_EMAIL)))
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_for_an_unknown_user_is_forbidden_like_a_wrong_hash()
    {
        $unknown = $this->json('POST', $this->signedUrl(999999, sha1($this->user->email)));
        $wrong   = $this->json('POST', $this->signedUrl($this->user->id, sha1(EmailVerificationTestData::OTHER_EMAIL)));

        $unknown->assertForbidden();
        $this->assertSame($wrong->json(), $unknown->json());
    }

    #[Test]
    public function test_verification_link_is_no_longer_valid_once_the_email_has_changed()
    {
        $url = $this->verificationUrl($this->user);
        $this->user->forceFill(['email' => EmailVerificationTestData::NEW_EMAIL])->save();

        $this->json('POST', $url)->assertForbidden();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_with_an_expired_signature_is_forbidden()
    {
        $url = $this->verificationUrl($this->user);

        $this->travel(61)->minutes();

        $this->json('POST', $url)->assertForbidden();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_is_throttled()
    {
        for ($i = 0; $i < 6; $i++) {
            $this->json('POST', $this->signedUrl($this->user->id, sha1(EmailVerificationTestData::OTHER_EMAIL)))
                ->assertForbidden();
        }

        $this->json('POST', $this->verificationUrl($this->user))->assertStatus(429);
    }

    private function resendUrl(User $user, ?string $hash = null) : string
    {
        return '/user/email/verify/' . $user->id . '/' . ($hash ?? sha1($user->email)) . '/resend';
    }

    #[Test]
    public function test_resend_from_a_link_sends_a_new_link_without_any_session()
    {
        Notification::fake();

        $this->json('POST', $this->resendUrl($this->user))->assertNoContent();

        $this->assertGuest();
        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
    }

    #[Test]
    public function test_resend_from_an_expired_link_is_possible()
    {
        Notification::fake();
        $this->travel(2)->hours();

        $this->json('POST', $this->resendUrl($this->user))->assertNoContent();

        Notification::assertSentTo($this->user, VerifyEmail::class);
    }

    #[Test]
    public function test_resend_sends_the_link_to_the_address_of_the_account_only()
    {
        Notification::fake();

        $this->json('POST', $this->resendUrl($this->user), ['email' => EmailVerificationTestData::OTHER_EMAIL])->assertNoContent();

        Notification::assertSentOnDemandTimes(VerifyEmail::class, 0);
        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
        $this->assertSame($this->user->email, $this->user->routeNotificationFor('mail', new VerifyEmail));
    }

    #[Test]
    public function test_resend_gives_the_same_answer_whatever_the_link_designates()
    {
        Notification::fake();
        $verified = User::factory()->create();
        $sso      = User::factory()->ssoUser()->unverified()->create();
        $other    = User::factory()->unverified()->create();

        $answers = collect([
            $this->json('POST', $this->resendUrl($this->user)),
            $this->json('POST', '/user/email/verify/999999/' . sha1($this->user->email) . '/resend'),
            $this->json('POST', $this->resendUrl($other, sha1(EmailVerificationTestData::OTHER_EMAIL))),
            $this->json('POST', $this->resendUrl($verified)),
            $this->json('POST', $this->resendUrl($sso)),
        ]);

        $answers->each->assertNoContent();
        $this->assertCount(1, $answers->map(fn ($answer) => $answer->getContent())->unique());
        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
        Notification::assertNotSentTo([$verified, $sso, $other], VerifyEmail::class);
    }

    #[Test]
    public function test_resend_sends_nothing_when_the_hash_no_longer_matches_the_address()
    {
        Notification::fake();
        $url = $this->resendUrl($this->user);
        $this->user->forceFill(['email' => EmailVerificationTestData::NEW_EMAIL])->save();

        $this->json('POST', $url)->assertNoContent();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_resend_sends_nothing_when_verification_is_not_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification(false);

        $this->json('POST', $this->resendUrl($this->user))->assertNoContent();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_resend_swallows_sending_failures()
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->json('POST', $this->resendUrl($this->user))->assertNoContent();
    }

    #[Test]
    public function test_resend_is_limited_per_account_whatever_the_ip()
    {
        Notification::fake();

        // Spread over distinct IPs so only the per-account limit can apply
        for ($i = 1; $i <= EmailVerificationController::RESEND_LIMIT_PER_ACCOUNT; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.' . $i])
                ->json('POST', $this->resendUrl($this->user))
                ->assertNoContent();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->json('POST', $this->resendUrl($this->user))
            ->assertStatus(429)
            ->assertJsonStructure(['message']);

        Notification::assertSentToTimes($this->user, VerifyEmail::class, EmailVerificationController::RESEND_LIMIT_PER_ACCOUNT);
    }

    #[Test]
    public function test_resend_limit_applies_to_unknown_accounts_too_so_it_leaks_nothing()
    {
        $url = '/user/email/verify/999999/' . sha1('a') . '/resend';

        for ($i = 1; $i <= EmailVerificationController::RESEND_LIMIT_PER_ACCOUNT; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.' . $i])->json('POST', $url)->assertNoContent();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->json('POST', $url)->assertStatus(429);
    }

    #[Test]
    public function test_resend_is_allowed_again_after_the_decay_period()
    {
        Notification::fake();

        for ($i = 1; $i <= EmailVerificationController::RESEND_LIMIT_PER_ACCOUNT; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.' . $i])->json('POST', $this->resendUrl($this->user))->assertNoContent();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->json('POST', $this->resendUrl($this->user))->assertStatus(429);

        $this->travel(EmailVerificationController::RESEND_DECAY_SECONDS + 1)->seconds();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])->json('POST', $this->resendUrl($this->user))->assertNoContent();
        Notification::assertSentToTimes($this->user, VerifyEmail::class, EmailVerificationController::RESEND_LIMIT_PER_ACCOUNT + 1);
    }

    #[Test]
    public function test_resend_is_throttled_by_ip()
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->json('POST', '/user/email/verify/' . (999000 + $i) . '/' . sha1('a') . '/resend')->assertNoContent();
        }

        $this->json('POST', '/user/email/verify/999999/' . sha1('a') . '/resend')->assertStatus(429);
    }

    #[Test]
    public function test_resend_is_rejected_in_demo_mode()
    {
        Notification::fake();
        config(['2fauth.config.isDemoApp' => true]);

        $this->json('POST', $this->resendUrl($this->user))->assertUnauthorized();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_resend_with_a_non_numeric_id_is_not_served()
    {
        $this->json('POST', '/user/email/verify/abc/' . sha1('a') . '/resend')->assertStatus(405);
    }

    #[Test]
    public function test_the_page_opened_by_the_link_is_public()
    {
        $this->get($this->verificationUrl($this->user))->assertOk();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_the_page_opened_by_the_link_does_not_verify_anything_by_itself()
    {
        $this->actingAs($this->user, 'web-guard')
            ->get($this->verificationUrl($this->user))
            ->assertOk();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_notice_serves_the_front_end_verify_page()
    {
        $this->actingAs($this->user, 'web-guard')
            ->get('/user/verify')
            ->assertOk();
    }

    #[Test]
    public function test_verification_notice_requires_authentication()
    {
        $this->get('/user/verify')->assertUnauthorized();
    }
}
