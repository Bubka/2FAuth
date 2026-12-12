<?php

namespace Tests\Feature\Http\Auth;

use App\Facades\Settings;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Models\User;
use App\Services\EmailChangeService;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * ResetPasswordControllerTest test class
 */
#[CoversClass(ResetPasswordController::class)]
#[CoversClass(User::class)]
class ResetPasswordControllerTest extends FeatureTestCase
{
    /**
     * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
     */
    protected $user;

    #[Test]
    public function test_submit_reset_password_without_input_returns_validation_error()
    {
        $response = $this->json('POST', '/user/password/reset', [
            'email'                 => '',
            'password'              => '',
            'password_confirmation' => '',
            'token'                 => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password', 'token']);
    }

    #[Test]
    public function test_submit_reset_password_with_invalid_data_returns_validation_error()
    {
        $response = $this->json('POST', '/user/password/reset', [
            'email'                 => 'qsdqsdqsd',
            'password'              => 'foofoofoo',
            'password_confirmation' => 'barbarbar',
            'token'                 => 'token',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    #[Test]
    public function test_submit_reset_password_with_too_short_pwd_returns_validation_error()
    {
        $response = $this->json('POST', '/user/password/reset', [
            'email'                 => 'foo@bar.com',
            'password'              => 'foo',
            'password_confirmation' => 'foo',
            'token'                 => 'token',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    #[Test]
    public function test_submit_reset_password_returns_success()
    {
        Notification::fake();

        $this->user = User::factory()->create();
        $token      = Password::broker()->createToken($this->user);

        $response = $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ]);

        $this->user->refresh();

        $response->assertOk();
        $this->assertTrue(Hash::check('newpassword', $this->user->password));
    }

    #[Test]
    public function test_reset_password_of_sso_account_is_rejected_by_default()
    {
        $this->user = User::factory()->create(['oauth_provider' => 'github', 'oauth_id' => 'foo']);
        $oldHash    = $this->user->password;
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertSame($oldHash, $this->user->fresh()->password);
    }

    #[Test]
    public function test_reset_password_of_sso_account_returns_same_error_as_invalid_token()
    {
        $this->user = User::factory()->create(['oauth_provider' => 'github', 'oauth_id' => 'foo']);
        $local      = User::factory()->create();
        $payload    = fn (User $user, string $token) => [
            'email'                 => $user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ];

        $sso     = $this->json('POST', '/user/password/reset', $payload($this->user, Password::broker()->createToken($this->user)));
        $invalid = $this->json('POST', '/user/password/reset', $payload($local, 'invalid-token'));

        $this->assertSame(
            $invalid->json('errors.email'),
            $sso->json('errors.email')
        );
    }

    #[Test]
    public function test_reset_password_of_non_admin_sso_account_is_rejected_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);

        $this->user = User::factory()->ssoUser()->create();
        $oldHash    = $this->user->password;
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertSame($oldHash, $this->user->fresh()->password);
    }

    #[Test]
    public function test_reset_password_of_sso_administrator_is_rejected_when_sso_is_enabled()
    {
        $this->user = User::factory()->ssoUser()->administrator()->create();
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])->assertStatus(422);
    }

    #[Test]
    public function test_reset_password_of_sso_administrator_succeeds_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);

        $this->user = User::factory()->ssoUser()->administrator()->create();
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])->assertOk();

        $this->assertTrue(Hash::check('newpassword', $this->user->fresh()->password));
    }

    #[Test]
    public function test_reset_password_marks_an_unverified_email_as_verified()
    {
        Notification::fake();
        $this->user = User::factory()->unverified()->create();
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])->assertOk();

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_failed_reset_password_does_not_verify_the_email()
    {
        $this->user = User::factory()->unverified()->create();

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => 'invalid-token',
        ])->assertStatus(422);

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_reset_password_cancels_the_pending_email_change()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $this->user = User::factory()->create();
        (new EmailChangeService)->request($this->user, EmailVerificationTestData::NEW_EMAIL);
        $token = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])->assertOk();

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function test_reset_password_logs_out_other_devices()
    {
        Notification::fake();
        Event::fake([OtherDeviceLogout::class]);
        $this->user = User::factory()->create();
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])->assertOk();

        Event::assertDispatched(OtherDeviceLogout::class);
    }

    #[Test]
    public function test_reset_password_revokes_the_personal_access_tokens_of_the_user_only()
    {
        Notification::fake();
        $this->user = User::factory()->create();
        $pat        = $this->createPersonalAccessToken($this->user);
        $otherPat   = $this->createPersonalAccessToken(User::factory()->create());
        $token      = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])->assertOk();

        $this->assertFalse($this->personalAccessTokenIsAccepted($pat));
        $this->assertTrue($this->personalAccessTokenIsAccepted($otherPat));
    }

    #[Test]
    public function test_failed_reset_password_keeps_the_personal_access_tokens()
    {
        $this->user = User::factory()->create();
        $pat        = $this->createPersonalAccessToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => 'invalid-token',
        ])->assertStatus(422);

        $this->assertTrue($this->personalAccessTokenIsAccepted($pat));
    }

    #[Test]
    public function test_reset_password_of_webauthn_only_account_is_rejected_and_opens_no_session()
    {
        $this->user = User::factory()->create();
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();
        $oldHash = $this->user->password;
        $token   = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email'])
            ->assertCookieMissing('laravel_token');

        $this->assertGuest();
        $this->assertSame($oldHash, $this->user->fresh()->password);
        $this->assertTrue($this->user->fresh()->usesWebauthnOnly());
    }

    #[Test]
    public function test_reset_password_of_webauthn_only_account_returns_same_error_as_invalid_token()
    {
        $this->user = User::factory()->create();
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();
        $local   = User::factory()->create();
        $payload = fn (User $user, string $token) => [
            'email'                 => $user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $token,
        ];

        $restricted = $this->json('POST', '/user/password/reset', $payload($this->user, Password::broker()->createToken($this->user)));
        $invalid    = $this->json('POST', '/user/password/reset', $payload($local, 'invalid-token'));

        $this->assertSame($invalid->json('errors.email'), $restricted->json('errors.email'));
    }

    #[Test]
    public function test_reset_password_route_is_throttled()
    {
        $this->user = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->json('POST', '/user/password/reset', [
                'email'                 => $this->user->email,
                'password'              => 'newpassword',
                'password_confirmation' => 'newpassword',
                'token'                 => 'invalid-token',
            ])->assertStatus(422);
        }

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => 'invalid-token',
        ])->assertStatus(429);
    }
}
