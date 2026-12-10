<?php

namespace App\Services\Auth;

use Firebase\JWT\JWT;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\Encrypter;
use Laravel\Passport\ApiTokenCookieFactory;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Issues browser API tokens bound to the session of the authenticated user.
 *
 * A token made through the parent make() method carries no binding claims and is rejected
 * by the ValidateBrowserApiToken middleware.
 */
class BrowserApiTokenCookieFactory extends ApiTokenCookieFactory
{
    protected BrowserApiTokenBinding $binding;

    /**
     * @var array<string, string>
     */
    protected array $bindingClaims = [];

    public function __construct(Config $config, Encrypter $encrypter, BrowserApiTokenBinding $binding)
    {
        parent::__construct($config, $encrypter);

        $this->binding = $binding;
    }

    /**
     * Create a new API token cookie bound to the given session.
     */
    public function makeFor(Authenticatable $user, string $sessionId, string $csrfToken) : Cookie
    {
        $this->bindingClaims = $this->binding->claimsFor($user, $sessionId);

        try {
            return $this->make($user->getAuthIdentifier(), $csrfToken);
        } finally {
            $this->bindingClaims = [];
        }
    }

    /**
     * Create a new JWT token for the given user ID and CSRF token.
     */
    protected function createToken(string|int $userId, string $csrfToken, int $expiration) : string
    {
        return JWT::encode([
            'sub'  => $userId,
            'csrf' => $csrfToken,
            'exp'  => $expiration,
            ...$this->bindingClaims,
        ], Passport::tokenEncryptionKey($this->encrypter), 'HS256');
    }
}
