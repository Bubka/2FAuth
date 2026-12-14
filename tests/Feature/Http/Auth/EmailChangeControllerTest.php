<?php

namespace Tests\Feature\Http\Auth;

use App\Http\Controllers\Auth\EmailChangeController;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Services\EmailChangeService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * EmailChangeControllerTest test class
 */
#[CoversClass(EmailChangeController::class)]
class EmailChangeControllerTest extends FeatureTestCase
{
    private User $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->enforceEmailVerification();
        $this->user = User::factory()->create();
    }

    /**
     * Create a pending email change for the user and return the plain token
     */
    private function createPendingRequest(?User $user = null) : string
    {
        $token = null;

        Notification::fake();
        (new EmailChangeService)->request($user ?? $this->user, EmailVerificationTestData::NEW_EMAIL);
        Notification::assertSentTo($user ?? $this->user, ConfirmEmailChange::class, function (ConfirmEmailChange $notification) use (&$token) {
            $token = (fn () => $this->token)->call($notification);

            return true;
        });

        return $token;
    }

    #[Test]
    public function test_confirm_replaces_the_email_and_returns_it()
    {
        $token = $this->createPendingRequest();

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertOk()
            ->assertExactJson(['email' => EmailVerificationTestData::NEW_EMAIL]);

        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $this->user->fresh()->email);
        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_confirm_is_available_to_an_unverified_user()
    {
        $this->user->forceFill(['email_verified_at' => null])->save();
        $token = $this->createPendingRequest();

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertOk();

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_confirm_with_wrong_token_returns_bad_request()
    {
        $this->createPendingRequest();

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => EmailVerificationTestData::WRONG_TOKEN])
            ->assertStatus(400)
            ->assertJsonStructure(['message']);

        $this->assertNotSame(EmailVerificationTestData::NEW_EMAIL, $this->user->fresh()->email);
    }

    #[Test]
    public function test_confirm_without_pending_request_returns_bad_request()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => EmailVerificationTestData::TOKEN])
            ->assertStatus(400);
    }

    #[Test]
    public function test_confirm_without_token_returns_validation_error()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('token');
    }

    #[Test]
    public function test_confirm_with_the_link_of_another_user_is_rejected()
    {
        $other = User::factory()->create();
        $token = $this->createPendingRequest($other);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertStatus(400);

        $this->assertDatabaseHas('email_change_requests', ['user_id' => $other->id]);
    }

    #[Test]
    public function test_confirm_when_the_address_has_been_taken_returns_validation_error()
    {
        $token = $this->createPendingRequest();
        User::factory()->create(['email' => EmailVerificationTestData::NEW_EMAIL]);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email')
            ->assertJsonPath('errors.email.0', __('error.email_change_address_taken'));
    }

    #[Test]
    public function test_confirm_when_the_address_has_been_taken_cancels_the_request()
    {
        $token = $this->createPendingRequest();
        User::factory()->create(['email' => EmailVerificationTestData::NEW_EMAIL]);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertStatus(422);

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
        $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/api/v1/user')
            ->assertJsonPath('pending_email', null);
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertStatus(400);
    }

    #[Test]
    public function test_resend_sends_a_new_link_and_invalidates_the_previous_one()
    {
        $firstToken = $this->createPendingRequest();
        Notification::fake();

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/resend')
            ->assertNoContent();

        Notification::assertSentTo($this->user, ConfirmEmailChange::class);
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $firstToken])
            ->assertStatus(400);
    }

    #[Test]
    public function test_resend_without_pending_request_returns_not_found()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/resend')
            ->assertNotFound();
    }

    #[Test]
    public function test_resend_returns_failed_dependency_when_the_mail_cannot_be_sent()
    {
        $this->createPendingRequest();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/resend')
            ->assertStatus(424)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_cancel_deletes_the_pending_request()
    {
        $token = $this->createPendingRequest();

        $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/user/email-change')
            ->assertNoContent();

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => $token])
            ->assertStatus(400);
    }

    #[Test]
    public function test_cancel_only_deletes_the_request_of_the_authenticated_user()
    {
        $other = User::factory()->create();
        (new EmailChangeService)->request($other, EmailVerificationTestData::OTHER_EMAIL);

        $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/user/email-change')
            ->assertNoContent();

        $this->assertDatabaseHas('email_change_requests', ['user_id' => $other->id]);
    }

    #[Test]
    public function test_endpoints_require_authentication()
    {
        $this->json('POST', '/user/email-change/confirm', ['token' => EmailVerificationTestData::TOKEN])->assertUnauthorized();
        $this->json('POST', '/user/email-change/resend')->assertUnauthorized();
        $this->json('DELETE', '/user/email-change')->assertUnauthorized();
    }

    #[Test]
    public function test_endpoints_are_rejected_in_demo_mode()
    {
        Config::set('2fauth.config.isDemoApp', true);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/confirm', ['token' => EmailVerificationTestData::TOKEN])
            ->assertUnauthorized();
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/user/email-change/resend')
            ->assertUnauthorized();
        $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/user/email-change')
            ->assertUnauthorized();
    }
}
