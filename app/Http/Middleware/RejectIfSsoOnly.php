<?php

namespace App\Http\Middleware;

use App\Facades\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class RejectIfSsoOnly
{
    /**
     * Reject the request, whoever the requester is, when authentication is restricted to SSO only.
     *
     * @param  Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Settings::get('useSsoOnly')) {
            Log::notice(sprintf('Request to %s rejected, it is not available while authentication is restricted to SSO only', $request->getPathInfo()));

            return response()->json(['message' => __('error.unsupported_with_sso_only')], Response::HTTP_METHOD_NOT_ALLOWED);
        }

        return $next($request);
    }
}
