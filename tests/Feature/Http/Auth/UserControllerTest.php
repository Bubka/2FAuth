<?php

namespace Tests\Feature\Http\Auth;

use App\Facades\Settings;
use App\Http\Controllers\Auth\UserController;
use App\Http\Middleware\RejectIfDemoMode;
use App\Http\Requests\UserUpdateRequest;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChangeRequested;
use App\Observers\UserObserver;
use App\Policies\UserPolicy;
use App\Services\EmailChangeService;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * UserControllerTest test class
 */
#[CoversClass(UserController::class)]
#[CoversClass(UserObserver::class)]
#[CoversClass(UserPolicy::class)]
#[CoversClass(RejectIfDemoMode::class)]
#[CoversClass(UserUpdateRequest::class)]
#[CoversClass(EmailChangeService::class)]
class UserControllerTest extends FeatureTestCase
{
    /**
     * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
     */
    protected $user;

    private const NEW_USERNAME = 'Jane DOE';

    private const NEW_EMAIL = 'janedoe@example.org';

    private const PASSWORD = UserFactory::USER_PASSWORD;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function test_update_user_returns_success()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => self::NEW_EMAIL,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'name'     => self::NEW_USERNAME,
                'id'       => $this->user->id,
                'email'    => self::NEW_EMAIL,
                'is_admin' => false,
            ])
            ->assertJsonStructure([
                'preferences',
            ]);

        $this->assertDatabaseHas('users', [
            'name'     => self::NEW_USERNAME,
            'id'       => $this->user->id,
            'email'    => self::NEW_EMAIL,
            'is_admin' => false,
        ]);
    }

    #[Test]
    public function test_update_user_without_changing_email_returns_success()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => $this->user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'name'     => self::NEW_USERNAME,
                'id'       => $this->user->id,
                'email'    => $this->user->email,
                'is_admin' => false,
            ]);

        $this->assertDatabaseHas('users', [
            'name'     => self::NEW_USERNAME,
            'id'       => $this->user->id,
            'email'    => $this->user->email,
            'is_admin' => false,
        ]);
    }

    #[Test]
    public function test_update_user_without_changing_name_returns_success()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => $this->user->name,
                'email'    => self::NEW_EMAIL,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'name'     => $this->user->name,
                'id'       => $this->user->id,
                'email'    => self::NEW_EMAIL,
                'is_admin' => false,
            ]);

        $this->assertDatabaseHas('users', [
            'name'     => $this->user->name,
            'id'       => $this->user->id,
            'email'    => self::NEW_EMAIL,
            'is_admin' => false,
        ]);
    }

    #[Test]
    public function test_update_user_with_uppercased_email_returns_success()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => strtoupper(self::NEW_EMAIL),
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'name'     => self::NEW_USERNAME,
                'id'       => $this->user->id,
                'email'    => self::NEW_EMAIL,
                'is_admin' => false,
            ]);

        $this->assertDatabaseHas('users', [
            'name'     => self::NEW_USERNAME,
            'id'       => $this->user->id,
            'email'    => self::NEW_EMAIL,
            'is_admin' => false,
        ]);
    }

    #[Test]
    public function test_update_user_in_demo_mode_returns_unchanged_user()
    {
        Config::set('2fauth.config.isDemoApp', true);

        $name  = $this->user->name;
        $email = $this->user->email;

        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => self::NEW_EMAIL,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'name'     => $name,
                'id'       => $this->user->id,
                'email'    => $email,
                'is_admin' => $this->user->is_admin,
            ]);

        $this->assertDatabaseHas('users', [
            'name'  => $name,
            'id'    => $this->user->id,
            'email' => $email,
        ]);
    }

    #[Test]
    public function test_update_user_passing_wrong_password_returns_bad_request()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => self::NEW_EMAIL,
                'password' => 'wrongPassword',
            ])
            ->assertStatus(400);
    }

    #[Test]
    public function test_update_user_of_sso_account_returns_bad_request()
    {
        $user = User::factory()->create(['oauth_provider' => 'github', 'oauth_id' => 'foo']);

        $this->actingAs($user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => self::NEW_EMAIL,
                'password' => self::PASSWORD,
            ])
            ->assertStatus(400);
    }

    #[Test]
    public function test_update_user_of_sso_administrator_returns_success_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);

        $user = User::factory()->administrator()->create(['oauth_provider' => 'github', 'oauth_id' => 'foo']);

        $this->actingAs($user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => self::NEW_USERNAME,
                'email'    => self::NEW_EMAIL,
                'password' => self::PASSWORD,
            ])
            ->assertOk();
    }

    #[Test]
    public function test_update_user_with_invalid_data_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => '',
                'email'    => '',
                'password' => self::PASSWORD,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_delete_user_returns_success()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/user', [
                'password' => self::PASSWORD,
            ])
            ->assertNoContent();
    }

    #[Test]
    public function test_delete_user_in_demo_mode_returns_unauthorized()
    {
        Config::set('2fauth.config.isDemoApp', true);

        $response = $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/user', [
                'password' => self::PASSWORD,
            ])
            ->assertUnauthorized()
            ->assertJsonStructure([
                'message',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_delete_user_passing_wrong_password_returns_bad_request()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/user', [
                'password' => 'wrongPassword',
            ])
            ->assertStatus(400);

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_delete_the_only_admin_returns_bad_request()
    {
        /**
         * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
         */
        $admin = User::factory()->administrator()->create();

        $this->assertDatabaseCount('users', 2);
        $this->assertEquals(1, User::admins()->count());

        $response = $this->actingAs($admin, 'web-guard')
            ->json('DELETE', '/user', [
                'password' => self::PASSWORD,
            ])
            ->assertStatus(400);

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function updatePayload(string $email = EmailVerificationTestData::NEW_EMAIL) : array
    {
        return [
            'name'     => self::NEW_USERNAME,
            'email'    => $email,
            'password' => self::PASSWORD,
        ];
    }

    #[Test]
    public function test_update_email_with_enforced_verification_creates_a_pending_request()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $currentEmail = $this->user->email;

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertOk()
            ->assertJsonFragment([
                'name'          => self::NEW_USERNAME,
                'email'         => $currentEmail,
                'pending_email' => EmailVerificationTestData::NEW_EMAIL,
            ]);

        $this->assertDatabaseHas('users', ['id' => $this->user->id, 'email' => $currentEmail, 'name' => self::NEW_USERNAME]);
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id, 'email' => EmailVerificationTestData::NEW_EMAIL]);
        Notification::assertSentToTimes($this->user, ConfirmEmailChange::class, 1);
    }

    #[Test]
    public function test_update_email_with_enforced_verification_warns_the_current_address_of_a_verified_account()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertOk();

        Notification::assertSentToTimes($this->user, EmailChangeRequested::class, 1);
    }

    #[Test]
    public function test_update_email_of_an_unverified_account_does_not_warn_the_current_address()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $this->user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertOk();

        Notification::assertSentToTimes($this->user, ConfirmEmailChange::class, 1);
        Notification::assertNotSentTo($this->user, EmailChangeRequested::class);
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_update_email_again_replaces_the_pending_request()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->actingAs($this->user, 'web-guard')->json('PUT', '/user', $this->updatePayload())->assertOk();
        $this->actingAs($this->user, 'web-guard')->json('PUT', '/user', $this->updatePayload(EmailVerificationTestData::OTHER_EMAIL))->assertOk();

        $this->assertDatabaseCount('email_change_requests', 1);
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id, 'email' => EmailVerificationTestData::OTHER_EMAIL]);
    }

    #[Test]
    public function test_update_email_with_the_current_address_in_another_case_changes_nothing()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload(strtoupper($this->user->email)))
            ->assertOk();

        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_update_name_only_with_enforced_verification_creates_no_request()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload($this->user->email))
            ->assertOk();

        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_update_email_with_an_already_used_address_returns_validation_error()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $other = User::factory()->create();

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload($other->email))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('email_change_requests', 0);
    }

    #[Test]
    public function test_update_email_when_the_mail_cannot_be_sent_returns_failed_dependency_and_keeps_the_request()
    {
        $this->enforceEmailVerification();
        $currentEmail = $this->user->email;
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertStatus(424)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('users', ['id' => $this->user->id, 'email' => $currentEmail]);
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id, 'email' => EmailVerificationTestData::NEW_EMAIL]);
    }

    #[Test]
    public function test_update_email_without_enforced_verification_replaces_it_immediately_and_resets_verification()
    {
        Notification::fake();
        $resetToken = Password::broker()->createToken($this->user);

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertOk()
            ->assertJsonFragment([
                'email'         => EmailVerificationTestData::NEW_EMAIL,
                'email_verification_satisfied' => true,
                'pending_email' => null,
            ]);

        $user = $this->user->fresh();
        $this->assertSame(EmailVerificationTestData::NEW_EMAIL, $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertFalse(Password::broker()->tokenExists($user, $resetToken));
        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_update_email_without_enforced_verification_drops_a_stale_pending_request()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $this->actingAs($this->user, 'web-guard')->json('PUT', '/user', $this->updatePayload())->assertOk();
        $this->enforceEmailVerification(false);

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload(EmailVerificationTestData::OTHER_EMAIL))
            ->assertOk();

        $this->assertDatabaseCount('email_change_requests', 0);
        $this->assertSame(EmailVerificationTestData::OTHER_EMAIL, $this->user->fresh()->email);
    }

    #[Test]
    #[DataProvider('provideEnforcementStates')]
    public function test_update_email_in_demo_mode_changes_nothing_and_sends_nothing(bool $enforced)
    {
        Notification::fake();
        Config::set('2fauth.config.isDemoApp', true);
        $this->enforceEmailVerification($enforced);
        $currentEmail = $this->user->email;

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertOk()
            ->assertJsonFragment(['email' => $currentEmail, 'pending_email' => null]);

        $user = $this->user->fresh();
        $this->assertSame($currentEmail, $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function provideEnforcementStates() : array
    {
        return [
            'VERIFICATION_ENFORCED'     => [true],
            'VERIFICATION_NOT_ENFORCED' => [false],
        ];
    }

    #[Test]
    public function test_update_is_throttled()
    {
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->user, 'web-guard')
                ->json('PUT', '/user', array_merge($this->updatePayload(), ['password' => 'wrongPassword']))
                ->assertStatus(400);
        }

        $this->actingAs($this->user, 'web-guard')
            ->json('PUT', '/user', $this->updatePayload())
            ->assertStatus(429);
    }
}
