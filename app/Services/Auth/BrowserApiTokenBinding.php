<?php

namespace App\Services\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;

/**
 * Binds the Passport browser API token (laravel_token cookie) to the web session it was issued to.
 *
 * The token carries a fingerprint of the session id and a fingerprint of the user password hash.
 * It stops being accepted once the session is revoked (logout) or the password changes.
 */
class BrowserApiTokenBinding
{
    private const REVOKED_SESSION_CACHE_PREFIX = 'revoked-browser-api-token-session:';

    /**
     * Get the claims to embed in the browser API token of the given session.
     *
     * @return array{sid: string, pwd: string}
     */
    public function claimsFor(Authenticatable $user, string $sessionId) : array
    {
        return [
            'sid' => $this->fingerprint($sessionId),
            'pwd' => $this->fingerprint($user->getAuthPassword()),
        ];
    }

    /**
     * Check the claims of a browser API token against the user it authenticates.
     *
     * @param  array<string, mixed>  $claims
     */
    public function accepts(array $claims, Authenticatable $user) : bool
    {
        $sid = $claims['sid'] ?? null;
        $pwd = $claims['pwd'] ?? null;

        return is_string($sid)
            && is_string($pwd)
            && hash_equals($this->fingerprint($user->getAuthPassword()), $pwd)
            && ! Cache::has(self::REVOKED_SESSION_CACHE_PREFIX . $sid);
    }

    /**
     * Revoke the browser API tokens issued to a session, for as long as they could live.
     */
    public function revokeSession(string $sessionId) : void
    {
        Cache::put(
            self::REVOKED_SESSION_CACHE_PREFIX . $this->fingerprint($sessionId),
            true,
            now()->addMinutes((int) config('session.lifetime'))
        );
    }

    /**
     * Queue a fresh browser API token for the current session, to be used when the user password
     * has just changed and the browser must keep its access.
     */
    public function refreshCookie(Request $request) : void
    {
        Cookie::queue(app(BrowserApiTokenCookieFactory::class)->makeFor(
            $request->user(),
            $request->session()->getId(),
            $request->session()->token()
        ));
    }

    private function fingerprint(string $value) : string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
