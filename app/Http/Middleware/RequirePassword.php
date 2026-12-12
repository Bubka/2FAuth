<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\RequirePassword as Middleware;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Support\Facades\Auth;

class RequirePassword extends Middleware
{
    /**
     * Create a new middleware instance.
     *
     * Laravel only injects the password_timeout config value in its own middleware class,
     * not in subclasses, so it has to be forwarded explicitly.
     */
    public function __construct(ResponseFactory $responseFactory, UrlGenerator $urlGenerator)
    {
        parent::__construct($responseFactory, $urlGenerator, config('auth.password_timeout'));
    }

    /**
     * Determine if the confirmation timeout has expired.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int|null  $passwordTimeoutSeconds
     * @return bool
     */
    protected function shouldConfirmPassword($request, $passwordTimeoutSeconds = null) : bool
    {
        return $this->isConfirmationRequired($request, $passwordTimeoutSeconds);
    }

    /**
     * Determine if the user must (re)confirm its password to perform a sensitive action.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int|null  $passwordTimeoutSeconds
     */
    public function isConfirmationRequired($request, $passwordTimeoutSeconds = null) : bool
    {
        // Proxy-authenticated and SSO accounts have no usable password to confirm
        if (Auth::getDefaultDriver() === 'reverse-proxy-guard' || $request->user()->isPasswordUsageForbidden()) {
            return false;
        }

        return parent::shouldConfirmPassword($request, $passwordTimeoutSeconds);
    }
}
