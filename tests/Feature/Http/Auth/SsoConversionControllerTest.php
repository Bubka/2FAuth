<?php

namespace Tests\Feature\Http\Auth;

use App\Facades\Settings;
use App\Http\Controllers\Auth\SsoConversionController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(SsoConversionController::class)]
class SsoConversionControllerTest extends FeatureTestCase
{
    private const NEW_EMAIL = 'converted@example.org';

    private const NEW_PASSWORD = 'a-new-password-1';

    private User $sso;

    protected function setUp() : void
    {
        parent::setUp();

        $this->sso = User::factory()->ssoUser()->create(['oauth_id' => '12345']);
    }

    private function payload(string $token, array $overrides = []) : array
    {
        return array_merge([
            'token'                 => $token,
            'current_email'         => $this->sso->email,
            'email'                 => self::NEW_EMAIL,
            'password'              => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $overrides);
    }

    #[Test]
    public function test_convert_turns_the_sso_account_into_a_local_account()
    {
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $user = $this->sso->fresh();
        $this->assertNull($user->oauth_provider);
        $this->assertNull($user->oauth_id);
        $this->assertSame(self::NEW_EMAIL, $user->email);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertSame(0, DB::table('sso_conversions')->count());
    }

    #[Test]
    public function test_convert_revokes_the_personal_access_tokens()
    {
        $pat   = $this->createPersonalAccessToken($this->sso);
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $this->assertFalse($this->personalAccessTokenIsAccepted($pat));
    }

    #[Test]
    public function test_convert_resets_the_email_verification_and_sends_a_verification_link()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $this->sso->forceFill(['email_verified_at' => now()])->save();
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $user = $this->sso->fresh();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    #[Test]
    public function test_convert_sends_no_verification_link_when_verification_is_not_enforced()
    {
        Notification::fake();
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        Notification::assertNothingSent();
        $this->assertNull($this->sso->fresh()->email_verified_at);
    }

    #[Test]
    public function test_convert_succeeds_even_if_the_verification_mail_cannot_be_sent()
    {
        $this->enforceEmailVerification();
        $token = Password::broker('sso-conversion')->createToken($this->sso);
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $this->assertNull($this->sso->fresh()->oauth_provider);
    }

    #[Test]
    public function test_convert_revokes_pending_password_reset_token()
    {
        $resetToken = Password::broker()->createToken($this->sso);
        $token      = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
        $this->assertFalse(Password::broker()->tokenExists($this->sso->fresh(), $resetToken));
    }

    #[Test]
    public function test_convert_is_available_when_sso_is_enabled_and_restricted_to_sso_only()
    {
        Settings::set('enableSso', true);
        Settings::set('useSsoOnly', true);
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();
    }

    #[Test]
    public function test_convert_is_available_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();
    }

    #[Test]
    public function test_converted_account_can_login_with_its_new_credentials()
    {
        $token = Password::broker('sso-conversion')->createToken($this->sso);
        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $this->json('POST', '/user/login', [
            'email'    => self::NEW_EMAIL,
            'password' => self::NEW_PASSWORD,
        ])->assertOk();
    }

    #[Test]
    public function test_convert_with_invalid_token_is_rejected()
    {
        $this->json('POST', '/user/sso/convert', $this->payload('invalid-token'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);

        $this->assertSame('github', $this->sso->fresh()->oauth_provider);
    }

    #[Test]
    public function test_conversion_token_is_single_use()
    {
        $token = Password::broker('sso-conversion')->createToken($this->sso);
        $this->json('POST', '/user/sso/convert', $this->payload($token))->assertOk();

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['current_email' => self::NEW_EMAIL]))
            ->assertStatus(422);
    }

    #[Test]
    public function test_password_reset_token_cannot_be_used_to_convert()
    {
        $token = Password::broker()->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    }

    #[Test]
    public function test_convert_is_rejected_for_a_local_account()
    {
        $local = User::factory()->create();
        $token = Password::broker('sso-conversion')->createToken($local);

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['current_email' => $local->email]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    }

    #[Test]
    public function test_convert_is_rejected_for_an_sso_administrator()
    {
        $admin = User::factory()->ssoUser()->administrator()->create();
        $token = Password::broker('sso-conversion')->createToken($admin);

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['current_email' => $admin->email]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);

        $this->assertSame('github', $admin->fresh()->oauth_provider);
    }

    #[Test]
    public function test_convert_with_an_email_used_by_another_user_is_rejected()
    {
        $another = User::factory()->create();
        $token   = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['email' => strtoupper($another->email)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('github', $this->sso->fresh()->oauth_provider);
    }

    #[Test]
    public function test_convert_with_an_email_not_complying_with_the_restriction_policy_is_rejected()
    {
        Settings::set('restrictRegistration', true);
        Settings::set('restrictList', 'allowed@example.org');
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('github', $this->sso->fresh()->oauth_provider);
        $this->assertSame(1, DB::table('sso_conversions')->count());

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['email' => 'allowed@example.org']))->assertOk();
    }

    #[Test]
    public function test_convert_with_too_long_email_is_rejected()
    {
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['email' => str_repeat('a', 190) . '@example.org']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    #[Test]
    public function test_convert_can_keep_the_current_email()
    {
        $email = $this->sso->email;
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['email' => $email]))->assertOk();

        $this->assertSame($email, $this->sso->fresh()->email);
    }

    #[Test]
    public function test_convert_with_invalid_input_returns_validation_error()
    {
        $token = Password::broker('sso-conversion')->createToken($this->sso);

        $this->json('POST', '/user/sso/convert', $this->payload($token, ['email' => 'not-an-email', 'password_confirmation' => 'other']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }
}
