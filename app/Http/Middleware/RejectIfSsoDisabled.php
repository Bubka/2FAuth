<?php

namespace App\Http\Middleware;

use App\Facades\Settings;
use Closure;
use Illuminate\Http\Request;

class RejectIfSsoDisabled
{
    /**
     * Reject the request when SSO is disabled
     *
     * @param  Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (! Settings::get('enableSso')) {
            return redirect('/error?err=sso_disabled');
        }

        return $next($request);
    }
}
