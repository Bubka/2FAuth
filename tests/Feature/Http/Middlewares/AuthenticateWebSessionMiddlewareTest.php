<?php

namespace Tests\Feature\Http\Middlewares;

use App\Http\Middleware\AuthenticateWebSession;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(AuthenticateWebSession::class)]
class AuthenticateWebSessionMiddlewareTest extends FeatureTestCase
{
    private const SESSION_KEY = 'password_hash_web-guard';

    private const STALE_PASSWORD_HASH = 'password-hash-from-before-the-password-change';

    private User $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function test_it_accepts_a_session_opened_with_the_current_password()
    {
        $this->actingAs($this->user, 'web-guard')
            ->withSession([self::SESSION_KEY => $this->user->password])
            ->json('GET', '/')
            ->assertOk()
            ->assertCookie('laravel_token');
    }

    #[Test]
    public function test_it_rejects_an_xhr_request_from_a_session_opened_before_a_password_change()
    {
        $this->actingAs($this->user, 'web-guard')
            ->withSession([self::SESSION_KEY => self::STALE_PASSWORD_HASH])
            ->json('GET', '/', [], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnauthorized()
            ->assertCookieExpired('laravel_token');

        $this->assertGuest('web-guard');
    }

    #[Test]
    public function test_it_serves_a_page_load_as_guest_when_the_session_was_opened_before_a_password_change()
    {
        $this->actingAs($this->user, 'web-guard')
            ->withSession([self::SESSION_KEY => self::STALE_PASSWORD_HASH])
            ->json('GET', '/')
            ->assertOk()
            ->assertCookieExpired('laravel_token');

        $this->assertGuest('web-guard');
    }

    #[Test]
    public function test_it_is_skipped_when_the_default_guard_is_not_a_session_guard()
    {
        Config::set('2fauth.config.trustedProxies', '127.0.0.1');
        Config::set('auth.auth_proxy_headers.user', 'HTTP_REMOTE_USER');

        $this->app['auth']->shouldUse('reverse-proxy-guard');

        $this->withSession([self::SESSION_KEY => self::STALE_PASSWORD_HASH])
            ->json('GET', '/', [], ['HTTP_REMOTE_USER' => $this->user->name])
            ->assertOk();

        $this->assertAuthenticated('reverse-proxy-guard');
    }
}
