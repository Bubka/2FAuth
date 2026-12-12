<?php

namespace Tests\Feature\Http\Auth;

use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Auth\WebAuthnRecoveryCodeLoginController;
use App\Http\Requests\WebauthnRecoveryCodeLoginRequest;
use App\Models\User;
use App\Notifications\WebauthnRecoveryCodeUsedNotification;
use App\Services\WebauthnRecoveryCodeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\WebauthnRecoveryTestData;
use Tests\FeatureTestCase;

/**
 * WebAuthnRecoveryCodeLoginControllerTest test class
 */
#[CoversClass(WebAuthnRecoveryCodeLoginController::class)]
#[CoversClass(WebauthnRecoveryCodeLoginRequest::class)]
class WebAuthnRecoveryCodeLoginControllerTest extends FeatureTestCase
{
    protected User $user;

    /**
     * @var string[]
     */
    protected array $codes;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();

        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        $this->codes = (new WebauthnRecoveryCodeService)->generateFor($this->user);
    }

    #[Test]
    public function test_login_with_a_valid_code_signs_the_user_in()
    {
        Notification::fake();

        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $this->user->email,
            'recovery_code' => $this->codes[0],
        ])
            ->assertOk()
            ->assertJsonFragment([
                'message'                  => 'authenticated',
                'recovery'                 => true,
                'remaining_recovery_codes' => WebauthnRecoveryTestData::CODE_COUNT - 1,
            ]);

        $this->assertAuthenticatedAs($this->user);
        // The user must be able to register a new device without being asked for its password
        $this->assertNotNull(session('auth.password_confirmed_at'));
        Notification::assertSentTo($this->user, WebauthnRecoveryCodeUsedNotification::class);
    }

    #[Test]
    public function test_login_keeps_the_webauthn_only_restriction_and_the_credentials()
    {
        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $this->user->email,
            'recovery_code' => $this->codes[0],
        ])->assertOk();

        $this->assertTrue($this->user->refresh()->usesWebauthnOnly());
        $this->assertSame(1, $this->user->webAuthnCredentials()->count());
    }

    #[Test]
    public function test_login_consumes_the_code()
    {
        $payload = ['email' => $this->user->email, 'recovery_code' => $this->codes[0]];

        $this->json('POST', '/webauthn/login/recovery-code', $payload)->assertOk();

        $this->app['auth']->guard()->logout();

        $this->json('POST', '/webauthn/login/recovery-code', $payload)
            ->assertStatus(401);
    }

    #[Test]
    public function test_login_ignores_case_and_dashes_of_the_code()
    {
        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => strtoupper($this->user->email),
            'recovery_code' => strtolower(str_replace('-', '', $this->codes[0])),
        ])->assertOk();
    }

    #[Test]
    public function test_login_fails_the_same_way_for_wrong_code_unknown_email_and_account_without_codes()
    {
        $withoutCodes = User::factory()->create();

        $answers = [
            $this->json('POST', '/webauthn/login/recovery-code', ['email' => $this->user->email, 'recovery_code' => WebauthnRecoveryTestData::WRONG_CODE]),
            $this->json('POST', '/webauthn/login/recovery-code', ['email' => WebauthnRecoveryTestData::UNKNOWN_EMAIL, 'recovery_code' => $this->codes[0]]),
            $this->json('POST', '/webauthn/login/recovery-code', ['email' => $withoutCodes->email, 'recovery_code' => $this->codes[0]]),
        ];

        foreach ($answers as $answer) {
            $answer->assertStatus(401)->assertExactJson(['message' => 'unauthorized']);
        }

        $this->assertGuest();
    }

    #[Test]
    public function test_login_does_not_accept_the_code_of_another_user()
    {
        $other = User::factory()->create();

        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $other->email,
            'recovery_code' => $this->codes[0],
        ])->assertStatus(401);

        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, (new WebauthnRecoveryCodeService)->remainingCount($this->user));
    }

    #[Test]
    public function test_login_without_input_returns_validation_error()
    {
        $this->json('POST', '/webauthn/login/recovery-code', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'recovery_code']);
    }

    #[Test]
    public function test_login_is_throttled_after_too_many_failures()
    {
        $max = config('auth.throttle.login');

        for ($i = 0; $i < $max; $i++) {
            $this->json('POST', '/webauthn/login/recovery-code', [
                'email'         => $this->user->email,
                'recovery_code' => WebauthnRecoveryTestData::WRONG_CODE,
            ])->assertStatus(401);
        }

        // Even a valid code is refused once locked out
        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $this->user->email,
            'recovery_code' => $this->codes[0],
        ])->assertStatus(429);
    }

    #[Test]
    public function test_login_with_revoke_all_flushes_the_credentials_and_the_codes()
    {
        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $this->user->email,
            'recovery_code' => $this->codes[0],
            'revokeAll'     => true,
        ])
            ->assertOk()
            ->assertJsonFragment(['remaining_recovery_codes' => 0]);

        $this->user->refresh();

        $this->assertSame(0, $this->user->webAuthnCredentials()->count());
        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
        $this->assertFalse($this->user->usesWebauthnOnly());
    }

    #[Test]
    public function test_login_cancels_the_pending_recovery_requested_by_email()
    {
        DB::table(config('auth.passwords.webauthn.table'))->insert([
            'email'      => $this->user->email,
            'token'      => 'stored-token',
            'created_at' => now()->toDateTimeString(),
        ]);

        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $this->user->email,
            'recovery_code' => $this->codes[0],
        ])->assertOk();

        $this->assertNull(app(WebauthnCredentialBroker::class)->pendingSince($this->user));
    }

    #[Test]
    public function test_login_is_available_whether_or_not_the_account_is_restricted_to_security_devices()
    {
        $this->user['preferences->useWebauthnOnly'] = false;
        $this->user->save();

        $this->json('POST', '/webauthn/login/recovery-code', [
            'email'         => $this->user->email,
            'recovery_code' => $this->codes[0],
        ])->assertOk();

        $this->assertAuthenticatedAs($this->user);
    }
}
