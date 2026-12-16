<?php

namespace Tests\Feature\Http\Auth;

use App\Extensions\WebauthnStrictOriginCheck;
use App\Http\Controllers\Auth\WebAuthnLoginController;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laragear\WebAuthn\ByteBuffer;
use Laragear\WebAuthn\Challenge\Challenge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\WebauthnOriginTestData;
use Tests\FeatureTestCase;

/**
 * Exercises the real assertion validator (not mocked) with genuinely signed assertions
 * to check which client origins are allowed to log in.
 */
#[CoversClass(WebAuthnLoginController::class)]
#[CoversClass(WebauthnStrictOriginCheck::class)]
class WebAuthnLoginOriginTest extends FeatureTestCase
{
    private const GUARD = 'web-guard';

    private \OpenSSLAsymmetricKey $privateKey;

    private string $challenge;

    protected function setUp() : void
    {
        parent::setUp();

        config([
            'app.url'                   => WebauthnOriginTestData::APP_URL,
            'webauthn.relying_party.id' => null,
            'webauthn.origins'          => null,
        ]);

        DB::table('users')->delete();
        $user = User::factory()->create(['email' => WebauthnOriginTestData::EMAIL]);

        $this->privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->challenge  = random_bytes(16);

        DB::table('webauthn_credentials')->insert([
            'id'                   => WebauthnOriginTestData::CREDENTIAL_ID,
            'authenticatable_type' => User::class,
            'authenticatable_id'   => $user->id,
            'user_id'              => WebauthnOriginTestData::USER_HANDLE,
            'counter'              => 0,
            'rp_id'                => parse_url(WebauthnOriginTestData::APP_URL, PHP_URL_HOST),
            'origin'               => WebauthnOriginTestData::APP_ORIGIN,
            'aaguid'               => '00000000-0000-0000-0000-000000000000',
            'attestation_format'   => 'none',
            'public_key'           => Crypt::encryptString(openssl_pkey_get_details($this->privateKey)['key']),
            'updated_at'           => now(),
            'created_at'           => now(),
        ]);

        $this->session(['_webauthn' => new Challenge(new ByteBuffer($this->challenge), 60, false)]);
    }

    #[Test]
    public function test_login_with_the_app_origin_succeeds() : void
    {
        $this->json('POST', '/webauthn/login', $this->signedAssertion(WebauthnOriginTestData::APP_ORIGIN))
            ->assertOk();

        $this->assertAuthenticated(self::GUARD);
    }

    #[Test]
    #[DataProvider('provideRejectedOrigins')]
    public function test_login_with_an_unlisted_origin_is_rejected(string $origin) : void
    {
        $this->json('POST', '/webauthn/login', $this->signedAssertion($origin))
            ->assertUnauthorized();

        $this->assertGuest(self::GUARD);
    }

    public static function provideRejectedOrigins() : array
    {
        return [
            'child of the relying party id' => [WebauthnOriginTestData::CHILD_ORIGIN],
            'unrelated origin'              => [WebauthnOriginTestData::FOREIGN_ORIGIN],
        ];
    }

    #[Test]
    public function test_login_with_an_explicitly_allowed_origin_succeeds() : void
    {
        config(['webauthn.origins' => WebauthnOriginTestData::CHILD_ORIGIN]);

        $this->json('POST', '/webauthn/login', $this->signedAssertion(WebauthnOriginTestData::CHILD_ORIGIN))
            ->assertOk();

        $this->assertAuthenticated(self::GUARD);
    }

    /**
     * Build a login payload signed with the credential private key, as an authenticator would do.
     */
    private function signedAssertion(string $origin) : array
    {
        $clientData = json_encode([
            'type'        => 'webauthn.get',
            'challenge'   => $this->base64Url($this->challenge),
            'origin'      => $origin,
            'crossOrigin' => false,
        ]);

        $authenticatorData = hash('sha256', parse_url(WebauthnOriginTestData::APP_URL, PHP_URL_HOST), true)
            . chr(0x05)          // user present + user verified
            . pack('N', 1);      // signature counter

        openssl_sign($authenticatorData . hash('sha256', $clientData, true), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        $rawId = ByteBuffer::decodeBase64Url(WebauthnOriginTestData::CREDENTIAL_ID);

        return [
            'id'       => WebauthnOriginTestData::CREDENTIAL_ID,
            'rawId'    => base64_encode($rawId),
            'type'     => 'public-key',
            'response' => [
                'clientDataJSON'    => $this->base64Url($clientData),
                'authenticatorData' => $this->base64Url($authenticatorData),
                'signature'         => $this->base64Url($signature),
                'userHandle'        => WebauthnOriginTestData::USER_HANDLE,
            ],
            'email' => WebauthnOriginTestData::EMAIL,
        ];
    }

    private function base64Url(string $data) : string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
