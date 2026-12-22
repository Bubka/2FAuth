<?php

namespace App\Http\Middleware;

use App\Services\Auth\BrowserApiTokenCookieFactory;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Passport\Http\Middleware\CreateFreshApiToken;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class CustomCreateFreshApiToken extends CreateFreshApiToken
{
    protected BrowserApiTokenCookieFactory $browserCookieFactory;

    public function __construct(BrowserApiTokenCookieFactory $cookieFactory)
    {
        parent::__construct($cookieFactory);

        $this->browserCookieFactory = $cookieFactory;
    }

    /**
     * Handle an incoming request.
     *
     * The fresh token is bound to the session of the request.
     *
     * @param  (Closure(Request): (Response))  $next
     */
    public function handle(Request $request, Closure $next, ?string $guard = null) : BaseResponse
    {
        $this->guard = $guard;

        $response = $next($request);

        if ($this->shouldReceiveFreshToken($request, $response)) {
            $response->withCookie($this->browserCookieFactory->makeFor(
                $request->user($this->guard),
                $request->session()->getId(),
                $request->session()->token()
            ));
        }

        return $response;
    }

    /**
     * Determine if the request should receive a fresh token.
     *
     * @codeCoverageIgnore
     */
    protected function requestShouldReceiveFreshToken(Request $request) : bool
    {
        return ! is_null($request->user($this->guard));
    }
}
