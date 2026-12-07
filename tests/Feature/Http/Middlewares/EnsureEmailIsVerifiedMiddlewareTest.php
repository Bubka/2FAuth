<?php

namespace Tests\Feature\Http\Middlewares;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Models\TwoFAccount;
use App\Models\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Testing\TestResponse;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

/**
 * EnsureEmailIsVerifiedMiddlewareTest test class
 */
#[CoversClass(EnsureEmailIsVerified::class)]
class EnsureEmailIsVerifiedMiddlewareTest extends FeatureTestCase
{
    private const NOT_VERIFIED_MESSAGE = 'Your email address is not verified.';

    protected function setUp() : void
    {
        parent::setUp();

        $this->enforceEmailVerification();
    }

    /**
     * Resolve the {id} placeholder with an existing account, so route model binding cannot answer first
     */
    private function resolveUrl(string $url) : string
    {
        return str_replace('{id}', (string) TwoFAccount::factory()->create()->id, $url);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideRestrictedEndpoints() : array
    {
        return [
            'API_TWOFACCOUNTS_INDEX'   => ['GET', '/api/v1/twofaccounts', 'api-guard'],
            'API_TWOFACCOUNTS_STORE'   => ['POST', '/api/v1/twofaccounts', 'api-guard'],
            'API_TWOFACCOUNTS_COUNT'   => ['GET', '/api/v1/twofaccounts/count', 'api-guard'],
            'API_TWOFACCOUNTS_SHARES'  => ['GET', '/api/v1/twofaccounts/{id}/shares', 'api-guard'],
            'API_TWOFACCOUNTS_OWNER'   => ['PATCH', '/api/v1/twofaccounts/{id}/owner', 'api-guard'],
            'API_GROUPS_STORE'         => ['POST', '/api/v1/groups', 'api-guard'],
            'API_QRCODE_DECODE'        => ['POST', '/api/v1/qrcode/decode', 'api-guard'],
            'API_ICONS_UPLOAD'         => ['POST', '/api/v1/icons', 'api-guard'],
            'WEB_PAT_INDEX'            => ['GET', '/oauth/personal-access-tokens', 'web-guard'],
            'WEB_PAT_STORE'            => ['POST', '/oauth/personal-access-tokens', 'web-guard'],
            'WEB_WEBAUTHN_OPTIONS'     => ['POST', '/webauthn/register/options', 'web-guard'],
            'WEB_WEBAUTHN_CREDENTIALS' => ['GET', '/webauthn/credentials', 'web-guard'],
        ];
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideEndpointsOpenToUnverifiedUsers() : array
    {
        return [
            'API_USER_SHOW'        => ['GET', '/api/v1/user', 'api-guard'],
            'API_USER_PREFERENCES' => ['GET', '/api/v1/user/preferences', 'api-guard'],
            'API_FEATURES'         => ['GET', '/api/v1/features', 'api-guard'],
            'API_GROUPS_INDEX'     => ['GET', '/api/v1/groups', 'api-guard'],
            'API_ICONS_PACKS'      => ['GET', '/api/v1/icons/packs', 'api-guard'],
            'WEB_USER_LOGOUT'      => ['GET', '/user/logout', 'web-guard'],
        ];
    }

    /**
     * A restricted request is rejected with a dedicated message, whatever the kind of client.
     * Other kinds of 403 (e.g. policies) must not be mistaken for it.
     */
    private function assertRestricted(TestResponse $response) : void
    {
        $response->assertForbidden()->assertJsonPath('message', self::NOT_VERIFIED_MESSAGE);
    }

    private function assertNotRestricted(TestResponse $response) : void
    {
        $this->assertNotSame(self::NOT_VERIFIED_MESSAGE, $response->json('message'));
    }

    #[Test]
    #[DataProvider('provideRestrictedEndpoints')]
    public function test_restricted_endpoint_is_forbidden_to_unverified_user(string $method, string $url, string $guard)
    {
        $user = User::factory()->unverified()->create();

        $this->assertRestricted($this->actingAs($user, $guard)->json($method, $this->resolveUrl($url)));
    }

    #[Test]
    #[DataProvider('provideRestrictedEndpoints')]
    public function test_restricted_endpoint_is_reachable_by_verified_user(string $method, string $url, string $guard)
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, $guard)->json($method, $this->resolveUrl($url));

        $this->assertNotRestricted($response);
    }

    #[Test]
    #[DataProvider('provideRestrictedEndpoints')]
    public function test_restricted_endpoint_is_reachable_by_unverified_user_when_verification_is_not_enforced(string $method, string $url, string $guard)
    {
        $this->enforceEmailVerification(false);
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user, $guard)->json($method, $this->resolveUrl($url));

        $this->assertNotRestricted($response);
    }

    #[Test]
    #[DataProvider('provideRestrictedEndpoints')]
    public function test_restricted_endpoint_is_reachable_by_unverified_sso_user(string $method, string $url, string $guard)
    {
        $user = User::factory()->ssoUser()->unverified()->create();

        $response = $this->actingAs($user, $guard)->json($method, $this->resolveUrl($url));

        $this->assertNotRestricted($response);
    }

    #[Test]
    public function test_restricted_endpoint_is_reachable_by_unverified_user_behind_a_reverse_proxy()
    {
        $user = User::factory()->unverified()->create();
        $this->app['auth']->shouldUse(EmailVerificationTestData::REVERSE_PROXY_GUARD);

        $middleware = new EnsureEmailIsVerified;
        $request    = request();
        $request->setUserResolver(fn () => $user);

        $response = $middleware->handle($request, fn () => response()->noContent());

        $this->assertSame(204, $response->getStatusCode());
    }

    #[Test]
    #[DataProvider('provideEndpointsOpenToUnverifiedUsers')]
    public function test_endpoint_is_open_to_unverified_user(string $method, string $url, string $guard)
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user, $guard)->json($method, $this->resolveUrl($url));

        $this->assertNotRestricted($response);
        $this->assertNotSame(403, $response->getStatusCode());
    }

    #[Test]
    public function test_account_management_endpoints_are_open_to_unverified_user()
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user, 'web-guard')
            ->json('PUT', '/user', [
                'name'     => EmailVerificationTestData::USERNAME,
                'email'    => $user->email,
                'password' => EmailVerificationTestData::PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => EmailVerificationTestData::PASSWORD,
                'password'              => EmailVerificationTestData::NEW_PASSWORD,
                'password_confirmation' => EmailVerificationTestData::NEW_PASSWORD,
            ])
            ->assertOk();
    }

    #[Test]
    public function test_admin_endpoints_remain_open_to_an_unverified_administrator()
    {
        $admin = User::factory()->administrator()->unverified()->create();

        $this->actingAs($admin, 'api-guard')
            ->json('GET', '/api/v1/settings')
            ->assertOk();
    }

    #[Test]
    public function test_a_request_without_user_is_rejected()
    {
        $this->json('GET', '/api/v1/twofaccounts')->assertUnauthorized();
    }
}
