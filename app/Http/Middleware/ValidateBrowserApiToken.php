<?php

namespace App\Http\Middleware;

use App\Services\Auth\BrowserApiTokenBinding;
use Closure;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Rejects the browser API tokens (laravel_token cookie) that are no longer bound to a live session,
 * i.e. issued to a session that has since logged out, or before the last password change.
 */
class ValidateBrowserApiToken
{
    protected BrowserApiTokenBinding $binding;

    protected Encrypter $encrypter;

    public function __construct(BrowserApiTokenBinding $binding, Encrypter $encrypter)
    {
        $this->binding   = $binding;
        $this->encrypter = $encrypter;
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next) : Response
    {
        // Personal access tokens are not bound to a session, and the reverse-proxy-guard
        // authenticates the user without the browser token.
        if ($request->bearerToken() || ! $request->hasCookie(Passport::cookie()) || config('auth.defaults.guard') === 'reverse-proxy-guard') {
            return $next($request);
        }

        // The guard authenticates the cookie token the way the auth middleware will do later
        $user = Auth::guard('api-guard')->user();

        if ($user && ! $this->binding->accepts($this->claims($request), $user)) {
            throw new AuthenticationException('Unauthenticated.', ['api-guard']);
        }

        return $next($request);
    }

    /**
     * Get the claims of the browser API token.
     *
     * @return array<string, mixed>
     */
    protected function claims(Request $request) : array
    {
        try {
            $jwt = $request->cookie(Passport::cookie());

            return (array) JWT::decode(
                Passport::$decryptsCookies
                    ? CookieValuePrefix::remove($this->encrypter->decrypt($jwt, Passport::$unserializesCookies))
                    : $jwt,
                new Key(Passport::tokenEncryptionKey($this->encrypter), 'HS256')
            );
        } catch (Throwable) {
            return [];
        }
    }
}
