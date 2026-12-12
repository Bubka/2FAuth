<?php

namespace Tests\Feature\Http\Auth;

use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Auth\WebAuthnRecoveryController;
use App\Http\Requests\WebauthnRecoveryRequest;
use App\Models\User;
use App\Notifications\WebauthnRecoveryCompletedNotification;
use App\Providers\AuthServiceProvider;
use App\Services\WebauthnRecoveryCodeService;
use Database\Factories\UserFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\WebauthnRecoveryTestData;
use Tests\FeatureTestCase;

/**
 * WebAuthnRecoveryControllerTest test class
 */
#[CoversClass(WebAuthnRecoveryController::class)]
#[CoversClass(WebauthnCredentialBroker::class)]
#[CoversClass(WebauthnRecoveryRequest::class)]
#[CoversClass(AuthServiceProvider::class)]
class WebAuthnRecoveryControllerTest extends FeatureTestCase
{
    protected User $user;

    protected Carbon $now;

    const STORED_TOKEN_VALUE = '$2y$10$P6q8rl8te5QaO1EdpyJcNO0s9VFlVgf62KaItQhrPTskxfyu97mlW';

    const ACTUAL_TOKEN_VALUE = '9e583e3fb6c32034164ac62415c9657dcbd1fb861b434340b08a94c2075cac66';

    const CREDENTIAL_ID = '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg';

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();

        Date::setTestNow($this->now = Date::create(2022, 11, 16, 9, 4));

        DB::table(config('auth.passwords.webauthn.table'))->insert([
            'email'      => $this->user->email,
            'token'      => self::STORED_TOKEN_VALUE,
            'created_at' => $this->now->toDateTimeString(),
        ]);
    }

    #[Test]
    public function test_recover_fails_if_no_recovery_is_set()
    {
        DB::table(config('auth.passwords.webauthn.table'))->delete();

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('token');
    }

    #[Test]
    public function test_recover_with_wrong_token_returns_validation_error()
    {
        $response = $this->json('POST', '/webauthn/recover', [
            'token'    => 'wrong_token',
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(422)
            ->assertJsonMissingValidationErrors('email')
            ->assertJsonValidationErrors('token');
    }

    #[Test]
    public function test_recover_with_expired_token_returns_validation_error()
    {
        Date::setTestNow($now = Date::create(2020, 01, 01, 16, 30));

        DB::table(config('auth.passwords.webauthn.table'))->delete();
        DB::table(config('auth.passwords.webauthn.table'))->insert([
            'token'      => self::STORED_TOKEN_VALUE,
            'email'      => $this->user->email,
            'created_at' => $now->clone()->subHours(config('2fauth.webauthnRecovery.delayHours') + config('2fauth.webauthnRecovery.windowHours'))->subSecond()->toDateTimeString(),
        ]);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('token');
    }

    #[Test]
    public function test_recover_with_invalid_password_returns_authentication_error()
    {
        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => 'bad_password',
        ])
            ->assertStatus(401);
    }

    #[Test]
    public function test_recover_is_rejected_for_sso_account()
    {
        $this->user->update(['oauth_provider' => 'github']);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(401);
    }

    #[Test]
    public function test_recover_returns_validation_error_when_no_user_exists()
    {
        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => 'no@user.com',
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(422)
            ->assertJsonMissingValidationErrors('password')
            ->assertJsonMissingValidationErrors('token')
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function test_recover_returns_success()
    {
        $response = $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(200);

        $this->assertDatabaseMissing(config('auth.passwords.webauthn.table'), [
            'token' => self::STORED_TOKEN_VALUE,
        ]);
    }

    #[Test]
    public function test_recover_revokes_the_personal_access_tokens()
    {
        $pat = $this->createPersonalAccessToken($this->user);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])->assertOk();

        $this->assertFalse($this->personalAccessTokenIsAccepted($pat));
    }

    #[Test]
    public function test_failed_recover_keeps_the_personal_access_tokens()
    {
        $pat = $this->createPersonalAccessToken($this->user);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => 'bad_password',
        ])->assertStatus(401);

        $this->assertTrue($this->personalAccessTokenIsAccepted($pat));
    }

    #[Test]
    public function test_recover_resets_useWebauthnOnly_user_preference()
    {
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();

        $response = $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(200);

        $this->user->refresh();

        $this->assertFalse($this->user->preferences['useWebauthnOnly']);
    }

    #[Test]
    public function test_recover_marks_an_unverified_email_as_verified()
    {
        $this->user->forceFill(['email_verified_at' => null])->save();

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(200);

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_failed_recover_does_not_verify_the_email()
    {
        $this->user->forceFill(['email_verified_at' => null])->save();

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => 'bad_password',
        ])
            ->assertStatus(401);

        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_revoke_all_credentials_clear_registered_credentials()
    {
        DB::table('webauthn_credentials')->insert([
            'id'                   => self::CREDENTIAL_ID,
            'authenticatable_type' => \App\Models\User::class,
            'authenticatable_id'   => $this->user->id,
            'user_id'              => 'e8af6f703f8042aa91c30cf72289aa07',
            'counter'              => 0,
            'rp_id'                => 'http://localhost',
            'origin'               => 'http://localhost',
            'aaguid'               => '00000000-0000-0000-0000-000000000000',
            'attestation_format'   => 'none',
            'public_key'           => 'eyJpdiI6Imp0U0NVeFNNbW45KzEvMXpad2p2SUE9PSIsInZhbHVlIjoic0VxZ2I1WnlHM2lJakhkWHVkK2kzMWtibk1IN2ZlaExGT01qOElXMDdRTjhnVlR0TDgwOHk1S0xQUy9BQ1JCWHRLNzRtenNsMml1dVQydWtERjFEU0h0bkJGT2RwUXE1M1JCcVpablE2Y2VGV2YvVEE2RGFIRUE5L0x1K0JIQXhLVE1aNVNmN3AxeHdjRUo2V0hwREZSRTJYaThNNnB1VnozMlVXZEVPajhBL3d3ODlkTVN3bW54RTEwSG0ybzRQZFFNNEFrVytUYThub2IvMFRtUlBZamoyZElWKzR1bStZQ1IwU3FXbkYvSm1FU2FlMTFXYUo0SG9kc1BDME9CNUNKeE9IelE5d2dmNFNJRXBKNUdlVzJ3VHUrQWJZRFluK0hib0xvVTdWQ0ZISjZmOWF3by83aVJES1dxbU9Zd1lhRTlLVmhZSUdlWmlBOUFtcTM2ZVBaRWNKNEFSQUhENk5EaC9hN3REdnVFbm16WkRxekRWOXd4cVcvZFdKa2tlWWJqZWlmZnZLS0F1VEVCZEZQcXJkTExiNWRyQmxsZWtaSDRlT3VVS0ZBSXFBRG1JMjRUMnBKRXZxOUFUa2xxMjg2TEplUzdscVo2UytoVU5SdXk1OE1lcFN6aU05ZkVXTkdIM2tKM3Q5bmx1TGtYb1F5bGxxQVR3K3BVUVlia1VybDFKRm9lZDViNzYraGJRdmtUb2FNTEVGZmZYZ3lYRDRiOUVjRnJpcTVvWVExOHJHSTJpMnVBZ3E0TmljbUlKUUtXY2lSWDh1dE5MVDNRUzVRSkQrTjVJUU8rSGhpeFhRRjJvSEdQYjBoVT0iLCJtYWMiOiI5MTdmNWRkZGE5OTEwNzQ3MjhkYWVhYjRlNjk0MWZlMmI5OTQ4YzlmZWI1M2I4OGVkMjE1MjMxNjUwOWRmZTU2IiwidGFnIjoiIn0=',
            'updated_at'           => now(),
            'created_at'           => now(),
        ]);

        $response = $this->json('POST', '/webauthn/recover', [
            'token'     => self::ACTUAL_TOKEN_VALUE,
            'email'     => $this->user->email,
            'password'  => UserFactory::USER_PASSWORD,
            'revokeAll' => true,
        ])
            ->assertStatus(200);

        $this->assertDatabaseMissing('webauthn_credentials', [
            'authenticatable_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_recover_before_the_end_of_the_security_delay_is_refused()
    {
        config(['2fauth.webauthnRecovery.delayHours' => WebauthnRecoveryTestData::DELAY_HOURS]);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('token')
            ->assertJsonPath('available_at', $this->now->clone()->addHours(WebauthnRecoveryTestData::DELAY_HOURS)->toIso8601String());

        $this->assertGuest();
        $this->assertDatabaseHas(config('auth.passwords.webauthn.table'), ['token' => self::STORED_TOKEN_VALUE]);
    }

    #[Test]
    public function test_recover_after_the_security_delay_succeeds()
    {
        config(['2fauth.webauthnRecovery.delayHours' => WebauthnRecoveryTestData::DELAY_HOURS]);
        Date::setTestNow($this->now->clone()->addHours(WebauthnRecoveryTestData::DELAY_HOURS));

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])->assertOk();
    }

    #[Test]
    public function test_recover_after_the_usage_window_is_refused()
    {
        config(['2fauth.webauthnRecovery.delayHours' => WebauthnRecoveryTestData::DELAY_HOURS]);
        Date::setTestNow($this->now->clone()->addHours(WebauthnRecoveryTestData::DELAY_HOURS + WebauthnRecoveryTestData::WINDOW_HOURS)->addSecond());

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('token');
    }

    #[Test]
    public function test_recover_purges_the_recovery_codes_and_notifies_the_user()
    {
        Notification::fake();
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])->assertOk();

        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
        $this->assertNotNull(session('auth.password_confirmed_at'));
        Notification::assertSentTo($this->user, WebauthnRecoveryCompletedNotification::class);
    }

    #[Test]
    public function test_failed_recover_keeps_the_recovery_codes()
    {
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => WebauthnRecoveryTestData::WRONG_PASSWORD,
        ])->assertStatus(401);

        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $this->user->webauthnRecoveryCodes()->count());
    }

    #[Test]
    public function test_password_reset_cannot_feed_the_recovery_of_a_webauthn_only_account()
    {
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();
        $resetToken = Password::broker()->createToken($this->user);

        $this->json('POST', '/user/password/reset', [
            'email'                 => $this->user->email,
            'password'              => 'attacker-chosen-password',
            'password_confirmation' => 'attacker-chosen-password',
            'token'                 => $resetToken,
        ])->assertStatus(422);

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => 'attacker-chosen-password',
        ])->assertStatus(401);

        $this->assertTrue($this->user->fresh()->usesWebauthnOnly());
        $this->assertGuest();
    }

    #[Test]
    public function test_recover_is_refused_when_the_account_is_no_more_restricted_to_security_devices()
    {
        $this->user['preferences->useWebauthnOnly'] = false;
        $this->user->save();

        $this->json('POST', '/webauthn/recover', [
            'token'    => self::ACTUAL_TOKEN_VALUE,
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])->assertStatus(401);

        $this->assertGuest();
    }
}
