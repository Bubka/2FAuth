<?php

namespace Tests\Feature\Services;

use App\Facades\Settings;
use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChangeRequested;
use App\Services\EmailChangeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * EmailChangeServiceTest test class
 */
#[CoversClass(EmailChangeService::class)]
#[CoversClass(EmailChangeRequest::class)]
class EmailChangeServiceTest extends FeatureTestCase
{
    private User $user;

    private EmailChangeService $service;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user    = User::factory()->create();
        $this->service = new EmailChangeService;
    }

    /**
     * Run request() and return the plain token sent to the user
     */
    private function requestAndGetToken(string $email = EmailVerificationTestData::NEW_EMAIL) : string
    {
        $token = null;

        Notification::fake();
        $this->service->request($this->user, $email);
        Notification::assertSentTo($this->user, ConfirmEmailChange::class, function (ConfirmEmailChange $notification) use (&$token) {
            $token = (fn () => $this->token)->call($notification);

            return true;
        });

        return $token;
    }

    #[Test]
    public function test_request_stores_the_pending_email_with_a_hashed_token()
    {
        $token = $this->requestAndGetToken();

        $pending = $this->user->emailChangeRequest()->first();

        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $pending->email);
        $this->assertSame(hash('sha256', $token), $pending->token);
        $this->assertNotSame($token, $pending->token);
    }

    #[Test]
    public function test_request_notifies_the_new_address_only()
    {
        $this->requestAndGetToken();

        $notification = new ConfirmEmailChange(EmailVerificationTestData::NEW_EMAIL, EmailVerificationTestData::TOKEN);

        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $this->user->routeNotificationFor('mail', $notification));
        Notification::assertNotSentTo($this->user, EmailChangeRequested::class);
    }

    #[Test]
    public function test_request_discards_the_previous_request_and_its_link()
    {
        $firstToken  = $this->requestAndGetToken(EmailVerificationTestData::OTHER_EMAIL);
        $secondToken = $this->requestAndGetToken();

        $this->assertSame(1, EmailChangeRequest::where('user_id', $this->user->id)->count());
        $this->assertFalse($this->service->confirm($this->user, $firstToken));
        $this->assertTrue($this->service->confirm($this->user, $secondToken));
        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $this->user->fresh()->email);
    }

    #[Test]
    public function test_warn_current_address_sends_a_notification()
    {
        Notification::fake();

        $this->service->warnCurrentAddress($this->user, EmailVerificationTestData::NEW_EMAIL);

        Notification::assertSentTo($this->user, EmailChangeRequested::class);
    }

    #[Test]
    public function test_warn_current_address_swallows_sending_failures()
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->service->warnCurrentAddress($this->user, EmailVerificationTestData::NEW_EMAIL);

        $this->assertTrue(true);
    }

    #[Test]
    public function test_confirm_replaces_the_email_and_marks_it_as_verified()
    {
        $this->user->forceFill(['email_verified_at' => null])->save();
        $token = $this->requestAndGetToken();

        $this->assertTrue($this->service->confirm($this->user, $token));

        $user = $this->user->fresh();
        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $user->id]);
    }

    #[Test]
    public function test_confirm_is_single_use()
    {
        $token = $this->requestAndGetToken();

        $this->assertTrue($this->service->confirm($this->user, $token));
        $this->assertFalse($this->service->confirm($this->user->fresh(), $token));
    }

    #[Test]
    public function test_confirm_with_wrong_token_changes_nothing()
    {
        $originalEmail = $this->user->email;
        $this->requestAndGetToken();

        $this->assertFalse($this->service->confirm($this->user, EmailVerificationTestData::WRONG_TOKEN));

        $this->assertSame($originalEmail, $this->user->fresh()->email);
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_confirm_without_pending_request_returns_false()
    {
        $this->assertFalse($this->service->confirm($this->user, EmailVerificationTestData::TOKEN));
    }

    #[Test]
    public function test_confirm_is_bound_to_the_requesting_user()
    {
        $other = User::factory()->create();
        $token = $this->requestAndGetToken();

        $this->assertFalse($this->service->confirm($other, $token));
        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $this->user->emailChangeRequest()->value('email'));
    }

    #[Test]
    public function test_confirm_rejects_an_expired_link()
    {
        $token = $this->requestAndGetToken();

        Carbon::setTestNow(now()->addMinutes(EmailVerificationTestData::EXPIRATION_MINUTES)->addSecond());

        $this->assertFalse($this->service->confirm($this->user, $token));
        $this->assertNotSame(EmailVerificationTestData::NEW_EMAIL, $this->user->fresh()->email);
    }

    #[Test]
    public function test_confirm_accepts_a_link_that_is_about_to_expire()
    {
        $token = $this->requestAndGetToken();

        Carbon::setTestNow(now()->addMinutes(EmailVerificationTestData::EXPIRATION_MINUTES)->subSecond());

        $this->assertTrue($this->service->confirm($this->user, $token));
    }

    #[Test]
    public function test_confirm_rechecks_the_uniqueness_of_the_new_address()
    {
        $token = $this->requestAndGetToken();
        User::factory()->create(['email' => EmailVerificationTestData::NEW_EMAIL]);

        $this->expectException(ValidationException::class);

        $this->service->confirm($this->user, $token);
    }

    #[Test]
    public function test_confirm_does_not_change_the_email_when_the_new_address_has_been_taken()
    {
        $originalEmail = $this->user->email;
        $token         = $this->requestAndGetToken();
        User::factory()->create(['email' => EmailVerificationTestData::NEW_EMAIL]);

        try {
            $this->service->confirm($this->user, $token);
        } catch (ValidationException) {
        }

        $this->assertSame($originalEmail, $this->user->fresh()->email);
    }

    #[Test]
    public function test_confirm_cancels_the_request_when_the_new_address_has_been_taken()
    {
        $token = $this->requestAndGetToken();
        User::factory()->create(['email' => EmailVerificationTestData::NEW_EMAIL]);

        try {
            $this->service->confirm($this->user, $token);
            $this->fail('A ValidationException was expected');
        } catch (ValidationException $e) {
            $this->assertSame([__('error.email_change_address_taken')], $e->errors()['email']);
        }

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_confirm_after_the_cancellation_tells_the_link_is_no_longer_valid()
    {
        $token = $this->requestAndGetToken();
        User::factory()->create(['email' => EmailVerificationTestData::NEW_EMAIL]);

        try {
            $this->service->confirm($this->user, $token);
        } catch (ValidationException) {
        }

        $this->assertFalse($this->service->confirm($this->user, $token));
    }

    #[Test]
    public function test_first_confirmation_wins_when_two_accounts_requested_the_same_address()
    {
        $other      = User::factory()->create();
        $firstToken = $this->requestAndGetToken();
        $service    = $this->service;
        $otherToken = (function () use ($other, $service) {
            Notification::fake();
            $service->request($other, EmailVerificationTestData::NEW_EMAIL);
            $token = null;
            Notification::assertSentTo($other, ConfirmEmailChange::class, function (ConfirmEmailChange $notification) use (&$token) {
                $token = (fn () => $this->token)->call($notification);

                return true;
            });

            return $token;
        })();
        $otherEmail = $other->email;

        $this->assertTrue($this->service->confirm($this->user, $firstToken));

        try {
            $this->service->confirm($other, $otherToken);
            $this->fail('A ValidationException was expected');
        } catch (ValidationException) {
        }

        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $this->user->fresh()->email);
        $this->assertSame($otherEmail, $other->fresh()->email);
        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $other->id]);
    }

    #[Test]
    public function test_confirm_rechecks_the_registration_restrictions()
    {
        $token = $this->requestAndGetToken();
        Settings::set('restrictRegistration', true);
        Settings::set('restrictList', EmailVerificationTestData::RESTRICT_LIST);

        $this->expectException(ValidationException::class);

        $this->service->confirm($this->user, $token);
    }

    #[Test]
    public function test_confirm_keeps_the_request_when_it_is_refused_by_the_registration_restrictions()
    {
        $token = $this->requestAndGetToken();
        Settings::set('restrictRegistration', true);
        Settings::set('restrictList', EmailVerificationTestData::RESTRICT_LIST);

        try {
            $this->service->confirm($this->user, $token);
        } catch (ValidationException) {
        }

        // The restriction is a setting that can be relaxed: the request may still succeed later
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id]);
        $this->assertNotSame(EmailVerificationTestData::NEW_EMAIL, $this->user->fresh()->email);
    }

    #[Test]
    public function test_replace_without_verification_date_resets_the_verification()
    {
        $this->service->replace($this->user, EmailVerificationTestData::NEW_EMAIL, null);

        $user = $this->user->fresh();
        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $user->email);
        $this->assertNull($user->email_verified_at);
    }

    #[Test]
    public function test_replace_deletes_pending_change_request()
    {
        $this->requestAndGetToken(EmailVerificationTestData::OTHER_EMAIL);

        $this->service->replace($this->user, EmailVerificationTestData::NEW_EMAIL, null);

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_replace_deletes_tokens_bound_to_the_previous_address()
    {
        $resetToken    = Password::broker()->createToken($this->user);
        $webauthnToken = Password::broker('webauthn')->createToken($this->user);

        $this->service->replace($this->user, EmailVerificationTestData::NEW_EMAIL, now());

        $user = $this->user->fresh();
        $this->assertFalse(Password::broker()->tokenExists($user, $resetToken));
        $this->assertFalse(Password::broker('webauthn')->tokenExists($user, $webauthnToken));
        $this->assertDatabaseCount(config('auth.passwords.users.table'), 0);
        $this->assertDatabaseCount(config('auth.passwords.webauthn.table'), 0);
    }
}
