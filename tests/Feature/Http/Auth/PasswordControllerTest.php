<?php

namespace Tests\Feature\Http\Auth;

use App\Facades\Settings;
use App\Http\Controllers\Auth\PasswordController;
use App\Models\User;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * PasswordControllerTest test class
 */
#[CoversClass(PasswordController::class)]
class PasswordControllerTest extends FeatureTestCase
{
    /**
     * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
     */
    protected $user;

    private const PASSWORD = UserFactory::USER_PASSWORD;

    private const NEW_PASSWORD = 'newPassword';

    private const USER_NAME = 'John';

    private const USER_EMAIL = 'john@example.com';

    private const REVERSE_PROXY_GUARD = 'reverse-proxy-guard';

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function test_update_return_success()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_update_cancels_the_pending_email_change()
    {
        $this->user->emailChangeRequest()->create([
            'email' => EmailVerificationTestData::NEW_EMAIL,
            'token' => EmailVerificationTestData::TOKEN,
        ]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_update_with_wrong_current_password_keeps_the_pending_email_change()
    {
        $this->user->emailChangeRequest()->create([
            'email' => EmailVerificationTestData::NEW_EMAIL,
            'token' => EmailVerificationTestData::TOKEN,
        ]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => 'wrongPassword',
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400);

        $this->assertDatabaseHas('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_update_invalidates_previously_issued_reset_token()
    {
        $token = Password::broker()->createToken($this->user);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk();

        $this->assertFalse(Password::broker()->tokenExists($this->user->fresh(), $token));

        Auth::guard('web-guard')->logout();

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'token'                 => $token,
            'password'              => 'attackerPassword',
            'password_confirmation' => 'attackerPassword',
        ])->assertStatus(422);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->user->fresh()->password));
    }

    #[Test]
    public function test_update_logs_out_other_devices()
    {
        Event::fake([OtherDeviceLogout::class]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk()
            ->assertSessionHas(
                'password_hash_web-guard',
                Auth::guard('web-guard')->hashPasswordForCookie($this->user->fresh()->password)
            );

        Event::assertDispatched(OtherDeviceLogout::class);
    }

    #[Test]
    public function test_update_with_wrong_current_password_keeps_other_devices_logged_in()
    {
        Event::fake([OtherDeviceLogout::class]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::NEW_PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400);

        Event::assertNotDispatched(OtherDeviceLogout::class);
    }

    #[Test]
    public function test_update_passing_bad_current_pwd_return_bad_request()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::NEW_PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_update_passing_invalid_data_return_validation_error()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => null,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_update_pwd_of_reverse_proxy_user_return_bad_request()
    {
        Config::set('auth.auth_proxy_headers.user', 'HTTP_REMOTE_USER');
        Config::set('2fauth.config.trustedProxies', '127.0.0.1');

        $user = User::factory()->create([
            'name'  => self::USER_NAME,
            'email' => self::USER_EMAIL,
        ]);

        $this->app['auth']->shouldUse(self::REVERSE_PROXY_GUARD);

        $response = $this->json('PATCH', '/user/password', [
            'currentPassword'       => self::NEW_PASSWORD,
            'password'              => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], [
            'HTTP_REMOTE_USER' => self::USER_NAME,
        ])
            ->assertStatus(405)
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_update_pwd_of_oauth_user_return_bad_request()
    {
        $this->user = User::factory()->create([
            'name'           => self::USER_NAME,
            'email'          => self::USER_EMAIL,
            'password'       => self::PASSWORD,
            'is_admin'       => 1,
            'oauth_id'       => '12345',
            'oauth_provider' => 'github',
        ]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::NEW_PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_update_pwd_of_sso_administrator_succeeds_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);

        $this->user = User::factory()->ssoUser()->administrator()->create([
            'password' => self::PASSWORD,
            'oauth_id' => '12345',
        ]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk();
    }

    #[Test]
    public function test_update_pwd_of_non_admin_sso_user_is_rejected_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);

        $this->user = User::factory()->ssoUser()->create([
            'password' => self::PASSWORD,
            'oauth_id' => '12345',
        ]);

        $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => self::PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400);
    }

    #[Test]
    public function test_confirm_stores_the_confirmation_time_in_session()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/confirm-password', ['password' => self::PASSWORD])
            ->assertOk()
            ->assertSessionHas('auth.password_confirmed_at');
    }

    #[Test]
    public function test_confirm_with_wrong_password_is_rejected()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/confirm-password', ['password' => self::NEW_PASSWORD])
            ->assertUnauthorized()
            ->assertSessionMissing('auth.password_confirmed_at');
    }

    #[Test]
    public function test_confirm_without_password_is_rejected()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/confirm-password')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    #[Test]
    public function test_confirm_is_rejected_for_guests()
    {
        $this->json('POST', '/confirm-password', ['password' => self::PASSWORD])
            ->assertUnauthorized();
    }
}
