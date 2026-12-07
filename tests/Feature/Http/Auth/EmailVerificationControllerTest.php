<?php

namespace Tests\Feature\Http\Auth;

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Models\User;
use App\Notifications\VerifyEmail;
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

    #[Test]
    public function test_verification_link_verifies_the_email_and_redirects_to_accounts()
    {
        $this->actingAs($this->user, 'web-guard')
            ->get($this->verificationUrl($this->user))
            ->assertRedirect('/accounts');

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_with_an_unsigned_url_is_forbidden()
    {
        $this->actingAs($this->user, 'web-guard')
            ->get('/user/email/verify/' . $this->user->id . '/' . sha1($this->user->email))
            ->assertForbidden();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_with_a_wrong_hash_is_forbidden()
    {
        $this->actingAs($this->user, 'web-guard')
            ->get($this->verificationUrl($this->user, sha1(EmailVerificationTestData::OTHER_EMAIL)))
            ->assertForbidden();

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_of_another_user_is_forbidden()
    {
        $other = User::factory()->unverified()->create();

        $this->actingAs($this->user, 'web-guard')
            ->get($this->verificationUrl($other))
            ->assertForbidden();

        $this->assertNull($other->fresh()->email_verified_at);
    }

    #[Test]
    public function test_verification_link_is_no_longer_valid_once_the_email_has_changed()
    {
        $url = $this->verificationUrl($this->user);
        $this->user->forceFill(['email' => EmailVerificationTestData::NEW_EMAIL])->save();

        $this->actingAs($this->user, 'web-guard')
            ->get($url)
            ->assertForbidden();
    }

    #[Test]
    public function test_verification_link_with_an_expired_signature_is_forbidden()
    {
        $url = $this->verificationUrl($this->user);

        $this->travel(61)->minutes();

        $this->actingAs($this->user, 'web-guard')
            ->get($url)
            ->assertForbidden();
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
