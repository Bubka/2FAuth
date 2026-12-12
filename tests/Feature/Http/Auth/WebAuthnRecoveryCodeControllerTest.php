<?php

namespace Tests\Feature\Http\Auth;

use App\Http\Controllers\Auth\WebAuthnRecoveryCodeController;
use App\Models\User;
use App\Services\WebauthnRecoveryCodeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\WebauthnRecoveryTestData;
use Tests\FeatureTestCase;

/**
 * WebAuthnRecoveryCodeControllerTest test class
 */
#[CoversClass(WebAuthnRecoveryCodeController::class)]
class WebAuthnRecoveryCodeControllerTest extends FeatureTestCase
{
    protected User $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function test_store_generates_a_new_set_of_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);

        $response = $this->actingAs($this->user, 'web-guard')
            ->withPasswordConfirmed()
            ->json('POST', '/webauthn/recovery-codes')
            ->assertCreated()
            ->assertJsonCount(WebauthnRecoveryTestData::CODE_COUNT, 'codes');

        $this->assertTrue((new WebauthnRecoveryCodeService)->consume($this->user, $response->json('codes.0')));
    }

    #[Test]
    public function test_store_invalidates_the_previous_set()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        $old = (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->actingAs($this->user, 'web-guard')
            ->withPasswordConfirmed()
            ->json('POST', '/webauthn/recovery-codes')
            ->assertCreated();

        $this->assertFalse((new WebauthnRecoveryCodeService)->consume($this->user, $old[0]));
    }

    #[Test]
    public function test_store_requires_a_confirmed_password()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);

        $this->actingAs($this->user, 'web-guard')
            ->json('POST', '/webauthn/recovery-codes')
            ->assertStatus(423);

        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
    }

    #[Test]
    public function test_store_is_refused_without_security_device()
    {
        $this->actingAs($this->user, 'web-guard')
            ->withPasswordConfirmed()
            ->json('POST', '/webauthn/recovery-codes')
            ->assertStatus(422);
    }

    #[Test]
    public function test_destroy_revokes_all_the_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        $codes = (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->actingAs($this->user, 'web-guard')
            ->withPasswordConfirmed()
            ->json('DELETE', '/webauthn/recovery-codes')
            ->assertNoContent();

        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
        $this->assertFalse((new WebauthnRecoveryCodeService)->consume($this->user, $codes[0]));
    }

    #[Test]
    public function test_destroy_lifts_the_webauthn_only_restriction()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        (new WebauthnRecoveryCodeService)->generateFor($this->user);
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();

        $this->actingAs($this->user, 'web-guard')
            ->withPasswordConfirmed()
            ->json('DELETE', '/webauthn/recovery-codes')
            ->assertNoContent();

        $this->assertFalse($this->user->refresh()->usesWebauthnOnly());
    }

    #[Test]
    public function test_destroy_requires_a_confirmed_password()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/webauthn/recovery-codes')
            ->assertStatus(423);

        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $this->user->webauthnRecoveryCodes()->count());
    }
}
