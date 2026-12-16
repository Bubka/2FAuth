<?php

namespace Tests\Unit\Extensions;

use App\Extensions\WebauthnStrictOriginCheck;
use Laragear\WebAuthn\Assertion\Validator\AssertionValidation;
use Laragear\WebAuthn\Assertion\Validator\Pipes\CheckRelyingPartyIdContained as AssertionOriginCheck;
use Laragear\WebAuthn\Attestation\Validator\AttestationValidation;
use Laragear\WebAuthn\Attestation\Validator\Pipes\CheckRelyingPartyIdContained as AttestationOriginCheck;
use Laragear\WebAuthn\ByteBuffer;
use Laragear\WebAuthn\ClientDataJson;
use Laragear\WebAuthn\Exceptions\AssertionException;
use Laragear\WebAuthn\Exceptions\AttestationException;
use Laragear\WebAuthn\JsonTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\WebauthnOriginTestData;
use Tests\TestCase;

#[CoversClass(WebauthnStrictOriginCheck::class)]
class WebauthnStrictOriginCheckTest extends TestCase
{
    protected function setUp() : void
    {
        parent::setUp();

        config([
            'app.url'                    => WebauthnOriginTestData::APP_URL,
            'webauthn.relying_party.id'  => null,
            'webauthn.origins'           => null,
        ]);
    }

    private function assertion(string $origin) : AssertionValidation
    {
        $validation = new AssertionValidation(new JsonTransport([]));
        $validation->clientDataJson = new ClientDataJson('webauthn.get', $origin, ByteBuffer::makeRandom(16));

        return $validation;
    }

    private function attestation(string $origin) : AttestationValidation
    {
        $validation = new AttestationValidation(null, new JsonTransport([]));
        $validation->clientDataJson = new ClientDataJson('webauthn.create', $origin, ByteBuffer::makeRandom(16));

        return $validation;
    }

    private function passes(AssertionValidation|AttestationValidation $validation) : bool
    {
        $pipe = $validation instanceof AssertionValidation
            ? app(AssertionOriginCheck::class)
            : app(AttestationOriginCheck::class);

        try {
            $pipe->handle($validation, static fn () => true);
        } catch (AssertionException|AttestationException) {
            return false;
        }

        return true;
    }

    #[Test]
    public function test_strict_check_replaces_laragear_pipes_in_container() : void
    {
        $this->assertInstanceOf(WebauthnStrictOriginCheck::class, app(AssertionOriginCheck::class));
        $this->assertInstanceOf(WebauthnStrictOriginCheck::class, app(AttestationOriginCheck::class));
    }

    #[Test]
    public function test_app_origin_is_accepted() : void
    {
        $this->assertTrue($this->passes($this->assertion(WebauthnOriginTestData::APP_ORIGIN)));
        $this->assertTrue($this->passes($this->attestation(WebauthnOriginTestData::APP_ORIGIN)));
    }

    #[Test]
    #[DataProvider('provideRejectedOrigins')]
    public function test_unlisted_origins_are_rejected(string $origin) : void
    {
        $this->assertFalse($this->passes($this->assertion($origin)));
        $this->assertFalse($this->passes($this->attestation($origin)));
    }

    public static function provideRejectedOrigins() : array
    {
        return [
            'child of the app host'  => [WebauthnOriginTestData::CHILD_ORIGIN],
            'parent of the app host' => [WebauthnOriginTestData::PARENT_ORIGIN],
            'foreign origin'         => [WebauthnOriginTestData::FOREIGN_ORIGIN],
            'insecure scheme'        => [WebauthnOriginTestData::INSECURE_ORIGIN],
            'other port'             => [WebauthnOriginTestData::PORT_ORIGIN],
        ];
    }

    #[Test]
    public function test_child_of_relying_party_id_is_rejected() : void
    {
        config(['webauthn.relying_party.id' => WebauthnOriginTestData::RELYING_PARTY_ID]);

        $this->assertFalse($this->passes($this->assertion(WebauthnOriginTestData::CHILD_ORIGIN)));
        $this->assertTrue($this->passes($this->assertion(WebauthnOriginTestData::APP_ORIGIN)));
        $this->assertTrue($this->passes($this->assertion(WebauthnOriginTestData::PARENT_ORIGIN)));
    }

    #[Test]
    #[DataProvider('provideConfiguredOrigins')]
    public function test_explicitly_configured_origins_are_accepted(string $configured, string $origin) : void
    {
        config(['webauthn.origins' => $configured]);

        $this->assertTrue($this->passes($this->assertion($origin)));
    }

    public static function provideConfiguredOrigins() : array
    {
        return [
            'url entry'          => [WebauthnOriginTestData::ALLOWED_EXTRA_ORIGIN, WebauthnOriginTestData::ALLOWED_EXTRA_ORIGIN],
            'host entry'         => [WebauthnOriginTestData::ALLOWED_EXTRA_HOST, WebauthnOriginTestData::ALLOWED_EXTRA_ORIGIN],
            'comma separated'    => [WebauthnOriginTestData::FOREIGN_ORIGIN . ',' . WebauthnOriginTestData::ALLOWED_EXTRA_ORIGIN, WebauthnOriginTestData::ALLOWED_EXTRA_ORIGIN],
            'native app origin'  => [WebauthnOriginTestData::ANDROID_ORIGIN, WebauthnOriginTestData::ANDROID_ORIGIN],
        ];
    }

    #[Test]
    public function test_configured_origin_does_not_allow_its_children() : void
    {
        config(['webauthn.origins' => WebauthnOriginTestData::ALLOWED_EXTRA_HOST]);

        $this->assertFalse($this->passes($this->assertion('https://evil.' . WebauthnOriginTestData::ALLOWED_EXTRA_HOST)));
    }
}
