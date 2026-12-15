<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Cross-origin protection for the API when authentication is delegated to a reverse proxy.
 *
 * In this mode the identity is attached by the proxy, so a request (read or write) forged by a third
 * party page may be authenticated without the user's consent. The other guards
 * are not concerned by this middleware.
 */
class RejectCrossOriginProxyRequests
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (config('auth.defaults.guard') !== 'reverse-proxy-guard' || $this->isAllowed($request)) {
            return $next($request);
        }

        Log::warning('Cross-origin request rejected in reverse proxy mode', [
            'method'         => $request->method(),
            'path'           => $request->path(),
            'origin'         => $request->headers->get('Origin'),
            'sec-fetch-site' => $request->headers->get('Sec-Fetch-Site'),
        ]);

        return response()->json(['message' => __('error.unauthorized')], Response::HTTP_FORBIDDEN);
    }

    /**
     * Tell whether the request can go through. The order of the checks matters.
     */
    private function isAllowed(Request $request) : bool
    {
        // Every method but OPTIONS is checked, including safe ones: a GET can have side
        // effects (HOTP retrieval increments the counter) and, with a permissive CORS policy,
        // a cross-origin page can read its response (secrets) when the browser attaches
        // an ambient identity like a TLS client certificate.
        // The real method is used on purpose so that a spoofed method (_method or
        // X-HTTP-Method-Override) cannot downgrade a POST to an exempted one.
        // Preflight requests carry no identity and return no data.
        if ($request->getRealMethod() === 'OPTIONS') {
            return true;
        }

        $originHeader = $request->headers->get('Origin');
        $origin       = $originHeader === null ? null : $this->normalizeOrigin($originHeader);

        // Origins explicitly allowed by the administrator
        if ($origin !== null && in_array($origin, $this->allowedOrigins(), true)) {
            return true;
        }

        // When sent, Sec-Fetch-Site is authoritative. 'same-site' is rejected
        // because a sibling subdomain must not be trusted.
        $fetchSite = $request->headers->get('Sec-Fetch-Site');

        if ($fetchSite !== null) {
            return in_array($fetchSite, ['same-origin', 'none'], true);
        }

        // Neither header: the client is not a current web browser (script, native app, etc.)
        if ($originHeader === null) {
            return true;
        }

        // Fallback for plain HTTP and older browsers. The request Host header is not
        // used here, APP_URL is the reference.
        return $origin !== null && $origin === $this->normalizeOrigin((string) config('app.url'), true);
    }

    /**
     * The list of origins allowed by the administrator
     *
     * @return array<int, string>
     */
    private function allowedOrigins() : array
    {
        $entries = explode(',', (string) config('2fauth.config.authProxyAllowedOrigins'));

        return array_values(array_filter(array_map(
            fn (string $entry) => $this->normalizeOrigin(rtrim(trim($entry), '/')),
            $entries
        )));
    }

    /**
     * Return the scheme://host[:port] form of an origin, or null if it is not a valid one.
     * This rejects the 'null' origin and the '*' wildcard.
     *
     * @param  bool  $allowPath  Whether the input is a full URL to extract the origin from
     */
    private function normalizeOrigin(string $url, bool $allowPath = false) : ?string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || str_contains($parts['host'], '*')) {
            return null;
        }

        if (! $allowPath && array_diff(array_keys($parts), ['scheme', 'host', 'port'])) {
            return null;
        }

        $scheme      = strtolower($parts['scheme']);
        $port        = $parts['port'] ?? null;
        $defaultPort = ['http' => 80, 'https' => 443][$scheme] ?? null;

        return $scheme . '://' . strtolower($parts['host']) . ($port === null || $port === $defaultPort ? '' : ':' . $port);
    }
}
