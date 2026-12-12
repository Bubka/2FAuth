<?php

namespace Tests\Feature\Http\Middlewares;

use App\Facades\Settings;
use App\Http\Middleware\RequirePassword;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(RequirePassword::class)]
class RequirePasswordMiddlewareTest extends FeatureTestCase
{
    private const SESSION_KEY = 'auth.password_confirmed_at';

    private const GUARD = 'web-guard';

    private const PROTECTED_URL = '/webauthn/credentials/FAKE_CREDENTIAL_ID';

    /**
     * Must stay in sync with the password_timeout config value
     */
    private const TIMEOUT = 120;

    #[Test]
    #[DataProvider('provideProtectedEndPoints')]
    public function test_request_is_rejected_when_password_was_never_confirmed(string $method, string $url)
    {
        $this->actingAs(User::factory()->create(), self::GUARD)
            ->json($method, $url)
            ->assertStatus(Response::HTTP_LOCKED);
    }

    #[Test]
    #[DataProvider('provideProtectedEndPoints')]
    public function test_request_is_rejected_when_password_confirmation_has_expired(string $method, string $url)
    {
        $this->withSession([self::SESSION_KEY => now()->unix() - self::TIMEOUT - 1])
            ->actingAs(User::factory()->create(), self::GUARD)
            ->json($method, $url)
            ->assertStatus(Response::HTTP_LOCKED);
    }

    #[Test]
    public function test_request_passes_when_password_confirmation_is_recent()
    {
        $this->withSession([self::SESSION_KEY => now()->unix() - self::TIMEOUT + 10])
            ->actingAs(User::factory()->create(), self::GUARD)
            ->json('DELETE', self::PROTECTED_URL)
            ->assertNoContent();
    }

    #[Test]
    public function test_request_passes_after_confirming_the_password_through_the_endpoint()
    {
        $user = User::factory()->create();

        $this->actingAs($user, self::GUARD)
            ->json('DELETE', self::PROTECTED_URL)
            ->assertStatus(Response::HTTP_LOCKED);

        $this->json('POST', '/confirm-password', ['password' => UserFactory::USER_PASSWORD])
            ->assertOk();

        $this->json('DELETE', self::PROTECTED_URL)
            ->assertNoContent();
    }

    #[Test]
    public function test_sso_account_is_not_asked_for_a_password()
    {
        Settings::set('enableSso', true);

        $this->actingAs(User::factory()->ssoUser()->create(), self::GUARD)
            ->json('DELETE', self::PROTECTED_URL)
            ->assertNoContent();
    }

    #[Test]
    public function test_sso_administrator_is_asked_for_a_password_when_sso_is_disabled()
    {
        Settings::set('enableSso', false);

        $this->actingAs(User::factory()->ssoUser()->administrator()->create(), self::GUARD)
            ->json('DELETE', self::PROTECTED_URL)
            ->assertStatus(Response::HTTP_LOCKED);
    }

    #[Test]
    public function test_sso_administrator_is_not_asked_for_a_password_when_sso_is_enabled()
    {
        Settings::set('enableSso', true);

        $this->actingAs(User::factory()->ssoUser()->administrator()->create(), self::GUARD)
            ->json('DELETE', self::PROTECTED_URL)
            ->assertNoContent();
    }

    #[Test]
    public function test_confirmation_status_is_required_when_password_was_never_confirmed()
    {
        $this->actingAs(User::factory()->create(), self::GUARD)
            ->json('GET', '/confirm-password')
            ->assertOk()
            ->assertExactJson(['required' => true]);
    }

    #[Test]
    public function test_confirmation_status_is_required_when_confirmation_has_expired()
    {
        $this->withSession([self::SESSION_KEY => now()->unix() - self::TIMEOUT - 1])
            ->actingAs(User::factory()->create(), self::GUARD)
            ->json('GET', '/confirm-password')
            ->assertOk()
            ->assertExactJson(['required' => true]);
    }

    #[Test]
    public function test_confirmation_status_is_not_required_when_confirmation_is_recent()
    {
        $this->withSession([self::SESSION_KEY => now()->unix() - self::TIMEOUT + 10])
            ->actingAs(User::factory()->create(), self::GUARD)
            ->json('GET', '/confirm-password')
            ->assertOk()
            ->assertExactJson(['required' => false]);
    }

    #[Test]
    public function test_confirmation_status_is_not_required_for_sso_account()
    {
        Settings::set('enableSso', true);

        $this->actingAs(User::factory()->ssoUser()->create(), self::GUARD)
            ->json('GET', '/confirm-password')
            ->assertOk()
            ->assertExactJson(['required' => false]);
    }

    /**
     * Provide the endpoints that require a recent password confirmation
     */
    public static function provideProtectedEndPoints() : array
    {
        return [
            'WEBAUTHN_REGISTER_OPTIONS' => ['POST', '/webauthn/register/options'],
            'WEBAUTHN_REGISTER'         => ['POST', '/webauthn/register'],
            'WEBAUTHN_CREDENTIAL_DELETE' => ['DELETE', self::PROTECTED_URL],
            'OAUTH_PAT_STORE'           => ['POST', '/oauth/personal-access-tokens'],
            'OAUTH_PAT_DELETE'          => ['DELETE', '/oauth/personal-access-tokens/FAKE_TOKEN_ID'],
        ];
    }
}
