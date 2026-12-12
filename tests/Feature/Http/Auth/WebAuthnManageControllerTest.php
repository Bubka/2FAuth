<?php

namespace Tests\Feature\Http\Auth;

use Tests\Data\WebauthnRecoveryTestData;
use App\Services\WebauthnRecoveryCodeService;
use App\Http\Controllers\Auth\WebAuthnManageController;
use App\Http\Middleware\RejectIfReverseProxy;
use App\Models\Traits\WebAuthnManageCredentials;
use App\Models\User;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * WebAuthnManageControllerTest test class
 */
#[CoversClass(WebAuthnManageController::class)]
#[CoversClass(RejectIfReverseProxy::class)]
#[CoversTrait(WebAuthnManageCredentials::class)]
class WebAuthnManageControllerTest extends FeatureTestCase
{
    // use WithoutMiddleware;

    /**
     * @var \App\Models\User|\Illuminate\Contracts\Auth\Authenticatable
     */
    protected $user;

    public const CREDENTIAL_ID = '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg';

    public const CREDENTIAL_ID_RAW = '+VOLFKPY+/FuMI/sJ7gMllK76L3VoRUINj6lL/Z3qDg=';

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function test_index_returns_success_with_credentials()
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

        $response = $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/webauthn/credentials')
            ->assertStatus(200)
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'alias',
                ],
            ]);
    }

    #[Test]
    public function test_rename_returns_success_with_new_name()
    {
        DB::table('webauthn_credentials')->insert([
            'id'                   => self::CREDENTIAL_ID,
            'authenticatable_type' => \App\Models\User::class,
            'authenticatable_id'   => $this->user->id,
            'user_id'              => 'e8af6f703f8042aa91c30cf72289aa07',
            'alias'                => 'MyOldCredential',
            'counter'              => 0,
            'rp_id'                => 'http://localhost',
            'origin'               => 'http://localhost',
            'aaguid'               => '00000000-0000-0000-0000-000000000000',
            'attestation_format'   => 'none',
            'public_key'           => 'eyJpdiI6Imp0U0NVeFNNbW45KzEvMXpad2p2SUE9PSIsInZhbHVlIjoic0VxZ2I1WnlHM2lJakhkWHVkK2kzMWtibk1IN2ZlaExGT01qOElXMDdRTjhnVlR0TDgwOHk1S0xQUy9BQ1JCWHRLNzRtenNsMml1dVQydWtERjFEU0h0bkJGT2RwUXE1M1JCcVpablE2Y2VGV2YvVEE2RGFIRUE5L0x1K0JIQXhLVE1aNVNmN3AxeHdjRUo2V0hwREZSRTJYaThNNnB1VnozMlVXZEVPajhBL3d3ODlkTVN3bW54RTEwSG0ybzRQZFFNNEFrVytUYThub2IvMFRtUlBZamoyZElWKzR1bStZQ1IwU3FXbkYvSm1FU2FlMTFXYUo0SG9kc1BDME9CNUNKeE9IelE5d2dmNFNJRXBKNUdlVzJ3VHUrQWJZRFluK0hib0xvVTdWQ0ZISjZmOWF3by83aVJES1dxbU9Zd1lhRTlLVmhZSUdlWmlBOUFtcTM2ZVBaRWNKNEFSQUhENk5EaC9hN3REdnVFbm16WkRxekRWOXd4cVcvZFdKa2tlWWJqZWlmZnZLS0F1VEVCZEZQcXJkTExiNWRyQmxsZWtaSDRlT3VVS0ZBSXFBRG1JMjRUMnBKRXZxOUFUa2xxMjg2TEplUzdscVo2UytoVU5SdXk1OE1lcFN6aU05ZkVXTkdIM2tKM3Q5bmx1TGtYb1F5bGxxQVR3K3BVUVlia1VybDFKRm9lZDViNzYraGJRdmtUb2FNTEVGZmZYZ3lYRDRiOUVjRnJpcTVvWVExOHJHSTJpMnVBZ3E0TmljbUlKUUtXY2lSWDh1dE5MVDNRUzVRSkQrTjVJUU8rSGhpeFhRRjJvSEdQYjBoVT0iLCJtYWMiOiI5MTdmNWRkZGE5OTEwNzQ3MjhkYWVhYjRlNjk0MWZlMmI5OTQ4YzlmZWI1M2I4OGVkMjE1MjMxNjUwOWRmZTU2IiwidGFnIjoiIn0=',
            'updated_at'           => now(),
            'created_at'           => now(),
        ]);

        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/webauthn/credentials/' . self::CREDENTIAL_ID . '/name', [
                'name' => 'MyNewCredential',
            ])
            ->assertStatus(200)
            ->assertExactJson([
                'name' => 'MyNewCredential',
            ]);
    }

    #[Test]
    public function test_rename_invalid_data_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/webauthn/credentials/' . self::CREDENTIAL_ID . '/name', [
                'name' => null,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_rename_missing_credential_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/webauthn/credentials/unknown/name', [
                'name' => 'MyNewCredential',
            ])
            ->assertNotFound()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_index_as_reverse_proxy_returns_error()
    {
        $response = $this->actingAs($this->user, 'reverse-proxy-guard')
            ->json('GET', '/webauthn/credentials')
            ->assertStatus(405);
    }

    #[Test]
    public function test_rename_as_reverse_proxy_returns_error()
    {
        $response = $this->actingAs($this->user, 'reverse-proxy-guard')
            ->json('PATCH', '/webauthn/credentials/fqsdfqsdf/name')
            ->assertStatus(405);
    }

    #[Test]
    public function test_delete_as_reverse_proxy_returns_error()
    {
        $response = $this->actingAs($this->user, 'reverse-proxy-guard')
            ->json('DELETE', '/webauthn/credentials/dcnskldjnkljsrn')
            ->assertStatus(405);
    }

    #[Test]
    public function test_delete_returns_no_content()
    {
        $response = $this->withPasswordConfirmed()
            ->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/webauthn/credentials/sdCKktnsdK')
            ->assertNoContent();
    }

    #[Test]
    public function test_delete_of_the_last_device_purges_the_recovery_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->withPasswordConfirmed()
            ->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/webauthn/credentials/' . WebauthnRecoveryTestData::CREDENTIAL_ID)
            ->assertNoContent();

        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
    }

    #[Test]
    public function test_delete_keeps_the_recovery_codes_while_another_device_remains()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::OTHER_CREDENTIAL_ID);
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->withPasswordConfirmed()
            ->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/webauthn/credentials/' . WebauthnRecoveryTestData::CREDENTIAL_ID)
            ->assertNoContent();

        $this->assertSame(WebauthnRecoveryTestData::CODE_COUNT, $this->user->webauthnRecoveryCodes()->count());
    }

    #[Test]
    public function test_status_returns_devices_recovery_codes_and_recovery_request()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        $codes = (new WebauthnRecoveryCodeService)->generateFor($this->user);
        (new WebauthnRecoveryCodeService)->consume($this->user, $codes[0]);

        $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/webauthn')
            ->assertOk()
            ->assertJsonCount(1, 'credentials')
            ->assertJsonPath('credentials.0.id', WebauthnRecoveryTestData::CREDENTIAL_ID)
            ->assertJsonPath('recovery_codes.remaining', WebauthnRecoveryTestData::CODE_COUNT - 1)
            ->assertJsonPath('recovery_request.pending', false)
            ->assertJsonPath('recovery_request.available_at', null);
    }

    #[Test]
    public function test_status_never_exposes_the_recovery_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        $codes = (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $content = $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/webauthn')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString($codes[0], $content);
        $this->assertStringNotContainsString(WebauthnRecoveryCodeService::hash($codes[0]), $content);
    }

    #[Test]
    public function test_status_returns_the_availability_of_the_pending_recovery()
    {
        config(['2fauth.webauthnRecovery.delayHours' => WebauthnRecoveryTestData::DELAY_HOURS]);
        DB::table(config('auth.passwords.webauthn.table'))->insert([
            'email'      => $this->user->email,
            'token'      => 'stored-token',
            'created_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/webauthn')
            ->assertOk()
            ->assertJsonPath('recovery_request.pending', true)
            ->assertJsonPath('recovery_request.available_at', now()->addHours(WebauthnRecoveryTestData::DELAY_HOURS)->toIso8601String());
    }

    #[Test]
    public function test_status_of_a_user_without_anything_returns_empty_values()
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/webauthn')
            ->assertOk()
            ->assertJsonPath('credentials', [])
            ->assertJsonPath('recovery_codes.remaining', 0);
    }

    #[Test]
    public function test_status_requires_authentication()
    {
        $this->json('GET', '/webauthn')->assertUnauthorized();
    }
}
