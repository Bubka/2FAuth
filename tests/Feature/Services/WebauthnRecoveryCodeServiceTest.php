<?php

namespace Tests\Feature\Services;

use App\Models\User;
use App\Models\WebauthnRecoveryCode;
use App\Services\WebauthnRecoveryCodeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\WebauthnRecoveryTestData;
use Tests\FeatureTestCase;

/**
 * WebauthnRecoveryCodeServiceTest test class
 */
#[CoversClass(WebauthnRecoveryCodeService::class)]
#[CoversClass(WebauthnRecoveryCode::class)]
class WebauthnRecoveryCodeServiceTest extends FeatureTestCase
{
    protected User $user;

    protected WebauthnRecoveryCodeService $service;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user    = User::factory()->create();
        $this->service = new WebauthnRecoveryCodeService;
    }

    #[Test]
    public function test_generate_returns_the_configured_number_of_well_formed_unique_codes()
    {
        $codes = $this->service->generateFor($this->user);

        $this->assertCount(WebauthnRecoveryTestData::CODE_COUNT, $codes);
        $this->assertCount(WebauthnRecoveryTestData::CODE_COUNT, array_unique($codes));

        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}(-[A-Z2-9]{4}){3}$/', $code);
        }
    }

    #[Test]
    public function test_generate_stores_hashes_only()
    {
        $codes = $this->service->generateFor($this->user);

        $this->assertDatabaseMissing('webauthn_recovery_codes', ['code_hash' => $codes[0]]);
        $this->assertDatabaseHas('webauthn_recovery_codes', [
            'user_id'   => $this->user->id,
            'code_hash' => WebauthnRecoveryCodeService::hash($codes[0]),
        ]);
    }

    #[Test]
    public function test_generate_replaces_the_previous_set()
    {
        $old = $this->service->generateFor($this->user);
        $new = $this->service->generateFor($this->user);

        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $this->user->webauthnRecoveryCodes()->count());
        $this->assertFalse($this->service->consume($this->user, $old[0]));
        $this->assertTrue($this->service->consume($this->user, $new[0]));
    }

    #[Test]
    public function test_consume_accepts_a_code_only_once()
    {
        $codes = $this->service->generateFor($this->user);

        $this->assertTrue($this->service->consume($this->user, $codes[0]));
        $this->assertFalse($this->service->consume($this->user, $codes[0]));
        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT - 1, $this->service->remainingCount($this->user));
    }

    #[Test]
    public function test_consume_ignores_case_spaces_and_dashes()
    {
        $codes = $this->service->generateFor($this->user);

        $this->assertTrue($this->service->consume($this->user, ' ' . strtolower(str_replace('-', ' ', $codes[0])) . ' '));
    }

    #[Test]
    public function test_consume_rejects_wrong_and_empty_codes()
    {
        $this->service->generateFor($this->user);

        $this->assertFalse($this->service->consume($this->user, WebauthnRecoveryTestData::WRONG_CODE));
        $this->assertFalse($this->service->consume($this->user, ' - '));
    }

    #[Test]
    public function test_consume_rejects_the_code_of_another_user()
    {
        $other = User::factory()->create();
        $codes = $this->service->generateFor($other);

        $this->assertFalse($this->service->consume($this->user, $codes[0]));
        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $this->service->remainingCount($other));
    }

    #[Test]
    public function test_purge_deletes_all_codes_of_the_user_only()
    {
        $other = User::factory()->create();
        $this->service->generateFor($this->user);
        $this->service->generateFor($other);

        $this->service->purge($this->user);

        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $other->webauthnRecoveryCodes()->count());
    }

    #[Test]
    public function test_purge_if_no_credential_left_keeps_codes_while_a_device_remains()
    {
        $this->service->generateFor($this->user);
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);

        $this->service->purgeIfNoCredentialLeft($this->user);
        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $this->user->webauthnRecoveryCodes()->count());

        $this->user->flushCredentials();
        $this->service->purgeIfNoCredentialLeft($this->user);
        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
    }

    #[Test]
    public function test_codes_are_deleted_with_their_user()
    {
        $this->service->generateFor($this->user);

        $this->user->delete();

        $this->assertDatabaseCount('webauthn_recovery_codes', 0);
    }
}
