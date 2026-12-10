<?php

namespace Tests\Feature\Http\Middlewares;

use App\Http\Middleware\CustomCreateFreshApiToken;
use App\Http\Middleware\ValidateBrowserApiToken;
use App\Listeners\Authentication\RevokeBrowserApiToken;
use App\Models\User;
use App\Services\Auth\BrowserApiTokenBinding;
use App\Services\Auth\BrowserApiTokenCookieFactory;
use Database\Factories\UserFactory;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\ApiTokenCookieFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(ValidateBrowserApiToken::class)]
#[CoversClass(CustomCreateFreshApiToken::class)]
#[CoversClass(BrowserApiTokenBinding::class)]
#[CoversClass(BrowserApiTokenCookieFactory::class)]
#[CoversClass(RevokeBrowserApiToken::class)]
class ValidateBrowserApiTokenMiddlewareTest extends FeatureTestCase
{
    private const API_ENDPOINT = '/api/v1/user';

    private const TOKEN_COOKIE = 'laravel_token';

    private const NEW_PASSWORD = 'newPassword';

    private User $user;

    private string $csrfToken;

    private string $sessionId;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /**
     * Get the browser API token cookie value (encrypted) issued to a web session of the user.
     */
    private function browserTokenOfNewSession() : string
    {
        $this->sessionId = Str::random(40);

        $cookie = $this->actingAs($this->user, 'web-guard')
            ->withCredentials()
            ->withCookie(config('session.cookie'), $this->sessionId)
            ->json('GET', '/')
            ->assertOk()
            ->assertCookie(self::TOKEN_COOKIE)
            ->getCookie(self::TOKEN_COOKIE, false);

        $this->csrfToken = $this->app['session']->token();

        return $cookie->getValue();
    }

    private function logout() : void
    {
        $this->withCredentials()
            ->withCookie(config('session.cookie'), $this->sessionId)
            ->json('GET', '/user/logout')
            ->assertOk();
    }

    private function callApiWithBrowserToken(string $token)
    {
        return $this->withCredentials()
            ->withUnencryptedCookie(self::TOKEN_COOKIE, $token)
            ->withHeader('X-CSRF-TOKEN', $this->csrfToken)
            ->json('GET', self::API_ENDPOINT);
    }

    #[Test]
    public function test_it_accepts_a_token_bound_to_a_live_session()
    {
        $token = $this->browserTokenOfNewSession();

        $this->callApiWithBrowserToken($token)->assertOk();
    }

    #[Test]
    public function test_it_rejects_a_token_after_the_logout_of_its_session()
    {
        $token = $this->browserTokenOfNewSession();

        $this->logout();

        $this->callApiWithBrowserToken($token)->assertUnauthorized();
    }

    #[Test]
    public function test_it_keeps_accepting_the_token_of_another_session_after_a_logout()
    {
        $otherSessionToken = $this->browserTokenOfNewSession();
        $otherSessionCsrf  = $this->csrfToken;
        $this->browserTokenOfNewSession();

        $this->logout();

        $this->csrfToken = $otherSessionCsrf;

        $this->callApiWithBrowserToken($otherSessionToken)->assertOk();
    }

    #[Test]
    public function test_it_rejects_a_token_issued_before_a_password_change()
    {
        $token = $this->browserTokenOfNewSession();

        $this->user->update(['password' => Hash::make(self::NEW_PASSWORD)]);

        $this->callApiWithBrowserToken($token)->assertUnauthorized();
    }

    #[Test]
    public function test_the_session_changing_its_password_keeps_its_api_access()
    {
        $this->browserTokenOfNewSession();

        $refreshedToken = $this->actingAs($this->user, 'web-guard')
            ->withCredentials()
            ->withCookie(config('session.cookie'), $this->sessionId)
            ->json('PATCH', '/user/password', [
                'currentPassword'       => UserFactory::USER_PASSWORD,
                'password'              => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk()
            ->assertCookie(self::TOKEN_COOKIE)
            ->getCookie(self::TOKEN_COOKIE, false)
            ->getValue();

        $this->callApiWithBrowserToken($refreshedToken)->assertOk();
    }

    #[Test]
    public function test_it_rejects_a_token_without_binding_claims()
    {
        $encrypter = $this->app['encrypter'];
        $jwt       = (new ApiTokenCookieFactory($this->app['config'], $encrypter))
            ->make($this->user->id, 'csrf-token')
            ->getValue();
        $token = $encrypter->encrypt(CookieValuePrefix::create(self::TOKEN_COOKIE, $encrypter->getKey()) . $jwt, false);

        $this->csrfToken = 'csrf-token';

        $this->callApiWithBrowserToken($token)->assertUnauthorized();
    }
}
