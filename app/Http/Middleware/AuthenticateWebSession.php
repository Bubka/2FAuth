<?php

namespace App\Http\Middleware;

use App\Exceptions\StaleSessionException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Cookie;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out the sessions that were opened before the last password change of their user.
 *
 * The check relies on the SessionGuard API, so it is skipped when the default guard is
 * another one (i.e. reverse-proxy-guard or api-guard).
 *
 * XHR requests get a 401 response. Other requests (page loads) are served as guest so the SPA
 * boots and sends the user to the login view itself.
 */
class AuthenticateWebSession extends AuthenticateSession
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @param  Closure(Request): Response  $next
     */
    public function handle($request, Closure $next)
    {
        if (! $this->auth->guard() instanceof SessionGuard) {
            return $next($request);
        }

        try {
            return parent::handle($request, $next);
        } catch (StaleSessionException) {
            return $next($request);
        }
    }

    /**
     * Log the user out of the application.
     *
     * @param  Request  $request
     *
     * @throws AuthenticationException
     */
    protected function logout($request)
    {
        // The browser API token was issued to the dropped session, let the browser forget it
        Cookie::queue(Cookie::forget(Passport::cookie()));

        try {
            parent::logout($request);
        } catch (AuthenticationException $exception) {
            if ($request->ajax()) {
                throw $exception;
            }

            throw new StaleSessionException($exception->getMessage(), $exception->guards(), $exception->redirectTo($request));
        }
    }
}
