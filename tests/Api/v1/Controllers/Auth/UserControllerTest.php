<?php

namespace Tests\Api\v1\Controllers\Auth;

use App\Api\v1\Controllers\UserController;
use App\Api\v1\Resources\UserResource;
use App\Models\User;
use App\Services\WebauthnRecoveryCodeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\Data\WebauthnRecoveryTestData;
use Tests\FeatureTestCase;

/**
 * UserControllerTest test class
 */
#[CoversClass(UserController::class)]
#[CoversClass(UserResource::class)]
class UserControllerTest extends FeatureTestCase
{
    protected User $user;

    private const PREFERENCE_JSON_STRUCTURE = [
        'key',
        'value',
        'locked',
    ];

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function test_show_existing_user_when_authenticated_returns_success()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user')
            ->assertOk()
            ->assertJsonFragment([
                'id'       => $this->user->id,
                'name'     => $this->user->name,
                'email'    => $this->user->email,
                'oauth_provider' => $this->user->oauth_provider,
                'authenticated_by_proxy' => false,
                'is_admin' => $this->user->is_admin,
            ])
            ->assertJsonStructure([
                'preferences',
                'appSettings',
            ]);
    }

    #[Test]
    public function test_show_returns_verification_state_of_a_verified_user()
    {
        $this->enforceEmailVerification();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user')
            ->assertOk()
            ->assertJsonPath('email_verification_satisfied', true)
            ->assertJsonPath('pending_email', null);
    }

    #[Test]
    public function test_show_returns_not_verified_for_an_unverified_user_when_verification_is_enforced()
    {
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user, 'api-guard')
            ->json('GET', '/api/v1/user')
            ->assertOk()
            ->assertJsonPath('email_verification_satisfied', false);
    }

    #[Test]
    public function test_show_returns_verified_for_users_not_concerned_by_the_verification()
    {
        $this->enforceEmailVerification();
        $sso = User::factory()->ssoUser()->unverified()->create();

        $this->actingAs($sso, 'api-guard')
            ->json('GET', '/api/v1/user')
            ->assertJsonPath('email_verification_satisfied', true);

        $this->enforceEmailVerification(false);
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($unverified, 'api-guard')
            ->json('GET', '/api/v1/user')
            ->assertJsonPath('email_verification_satisfied', true);
    }

    #[Test]
    public function test_show_returns_verified_for_an_unverified_user_behind_a_reverse_proxy()
    {
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();
        $this->app['auth']->shouldUse(EmailVerificationTestData::REVERSE_PROXY_GUARD);

        $resource = (new UserResource($user))->toArray(request());

        $this->assertTrue($resource['email_verification_satisfied']);
    }

    #[Test]
    public function test_show_returns_the_pending_email()
    {
        $this->user->emailChangeRequest()->create([
            'email' => EmailVerificationTestData::NEW_EMAIL,
            'token' => EmailVerificationTestData::TOKEN,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user')
            ->assertOk()
            ->assertJsonPath('pending_email', EmailVerificationTestData::NEW_EMAIL);

        $this->assertStringNotContainsString(EmailVerificationTestData::TOKEN, $response->getContent());
    }

    #[Test]
    public function test_all_preferences_returns_consistent_json_structure()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences')
            ->assertOk()
            ->assertJsonStructure([
                '*' => self::PREFERENCE_JSON_STRUCTURE,
            ]);
    }

    #[Test]
    public function test_all_preferences_returns_preferences_with_default_config_values()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences')
            ->assertJsonCount(count(config('2fauth.preferences')), $key = null);

        foreach (config('2fauth.preferences') as $pref => $value) {
            $response->assertJsonFragment([
                'key'   => $pref,
                'value' => $value,
            ]);
        }
    }

    #[Test]
    public function test_all_preferences_returns_preferences_with_user_values()
    {
        $userPrefs = [];

        foreach (config('2fauth.preferences') as $pref => $value) {
            if (is_numeric($value)) {
                $userPrefs[$pref] = $value + 1;
            } elseif (is_string($value)) {
                $userPrefs[$pref] = $value . '_';
            } elseif (is_bool($value)) {
                $userPrefs[$pref] = ! $value;
            } else {
                $userPrefs[$pref] = '_';
            }

            $this->user['preferences->' . $pref] = $userPrefs[$pref];
        }

        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences')
            ->assertJsonCount(count(config('2fauth.preferences')), $key = null);

        foreach ($userPrefs as $pref => $value) {
            $response->assertJsonFragment([
                'key'   => $pref,
                'value' => $value,
            ]);
        }
    }

    #[Test]
    public function test_show_preference_returns_preference_with_default_config_value()
    {
        /**
         * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
         */
        $this->user = User::factory()->create();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences/showOtpAsDot')
            ->assertOk()
            ->assertExactJson([
                'key'    => 'showOtpAsDot',
                'value'  => config('2fauth.preferences.showOtpAsDot'),
                'locked' => false,
            ]);
    }

    #[Test]
    public function test_show_preference_returns_preference_with_locked_default_env_value()
    {
        // See .env.testing which sets USERPREF_DEFAULT__THEME=light
        // while config/2fauth.php sets the default value to 'system'

        /**
         * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
         */
        $this->user = User::factory()->create();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences/theme')
            ->assertOk()
            ->assertExactJson([
                'key'    => 'theme',
                'value'  => 'light',
                'locked' => true,
            ]);
    }

    #[Test]
    public function test_show_preference_returns_preference_with_custom_value()
    {
        $showOtpAsDot                            = ! config('2fauth.preferences.showOtpAsDot');
        $this->user['preferences->showOtpAsDot'] = $showOtpAsDot;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences/showOtpAsDot')
            ->assertJsonFragment([
                'key'   => 'showOtpAsDot',
                'value' => $showOtpAsDot,
            ]);
    }

    #[Test]
    public function test_show_preference_for_missing_preference_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/user/preferences/unknown')
            ->assertNotFound();
    }

    #[Test]
    public function test_set_preference_returns_updated_preference()
    {
        /**
         * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
         */
        $this->user = User::factory()->create();

        $showOtpAsDot = ! config('2fauth.preferences.showOtpAsDot');

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/showOtpAsDot', [
                'key'   => 'showOtpAsDot',
                'value' => $showOtpAsDot,
            ])
            ->assertCreated()
            ->assertExactJson([
                'key'   => 'showOtpAsDot',
                'value' => $showOtpAsDot,
            ]);
    }

    #[Test]
    public function test_set_preference_for_missing_preference_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/unknown', [
                'key'   => 'showOtpAsDot',
                'value' => true,
            ])
            ->assertNotFound();
    }

    #[Test]
    public function test_set_preference_with_invalid_data_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/showOtpAsDot', [
                'key'   => 'showOtpAsDot',
                'value' => null,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_set_preference_on_locked_preference_returns_forbidden()
    {
        // See .env.testing which sets USERPREF_LOCKED__THEME=true
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/theme', [
                'key'   => 'theme',
                'value' => 'system',
            ])
            ->assertStatus(403);
    }

    #[Test]
    public function test_set_preference_refuses_webauthn_only_without_recovery_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);

        $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/useWebauthnOnly', ['value' => true])
            ->assertStatus(422);

        $this->assertFalse($this->user->refresh()->usesWebauthnOnly());
    }

    #[Test]
    public function test_set_preference_refuses_webauthn_only_without_security_device()
    {
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/useWebauthnOnly', ['value' => true])
            ->assertStatus(422);
    }

    #[Test]
    public function test_set_preference_accepts_webauthn_only_with_device_and_recovery_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/useWebauthnOnly', ['value' => true])
            ->assertStatus(201);

        $this->assertTrue($this->user->refresh()->usesWebauthnOnly());
    }

    #[Test]
    public function test_set_preference_lets_the_user_disable_webauthn_only_without_recovery_codes()
    {
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();

        $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/user/preferences/useWebauthnOnly', ['value' => false])
            ->assertStatus(201);

        $this->assertFalse($this->user->refresh()->usesWebauthnOnly());
    }
}
