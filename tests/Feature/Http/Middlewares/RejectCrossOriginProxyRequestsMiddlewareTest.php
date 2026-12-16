<?php

namespace Tests\Feature\Http\Middlewares;

use App\Http\Middleware\RejectCrossOriginProxyRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(RejectCrossOriginProxyRequests::class)]
class RejectCrossOriginProxyRequestsMiddlewareTest extends FeatureTestCase
{
    protected function setUp() : void
    {
        parent::setUp();

        Config::set('auth.defaults.guard', 'reverse-proxy-guard');
        Config::set('app.url', 'https://2fauth.example.com:443/sub/');
        Config::set('2fauth.config.authProxyAllowedOrigins', ' https://ok.example.net/ ,chrome-extension://abcdef,*,null');
    }

    /**
     * @return array<string, array{string, array<string, string>, bool}>
     */
    public static function requestProvider() : array
    {
        $evil = 'https://attacker.invalid';

        return [
            'cross-site GET'               => ['GET', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => $evil], false],
            'cross-site HEAD'              => ['HEAD', ['Sec-Fetch-Site' => 'cross-site'], false],
            'same-site GET'                => ['GET', ['Sec-Fetch-Site' => 'same-site'], false],
            'same-origin GET'              => ['GET', ['Sec-Fetch-Site' => 'same-origin'], true],
            'allowed origin GET'           => ['GET', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://ok.example.net'], true],
            'no browser header GET'        => ['GET', [], true],
            'cross-site preflight'         => ['OPTIONS', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => $evil], true],
            'same-origin'                  => ['POST', ['Sec-Fetch-Site' => 'same-origin'], true],
            'user or extension initiated'  => ['DELETE', ['Sec-Fetch-Site' => 'none'], true],
            'cross-site'                   => ['POST', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => $evil], false],
            'same-site'                    => ['PATCH', ['Sec-Fetch-Site' => 'same-site'], false],
            'unknown fetch site'           => ['PUT', ['Sec-Fetch-Site' => 'foo'], false],
            'fetch site takes precedence'  => ['POST', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://2fauth.example.com'], false],
            'allowed origin'               => ['POST', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://OK.example.net:443'], true],
            'allowed extension'            => ['POST', ['Origin' => 'chrome-extension://abcdef'], true],
            'no browser header'            => ['POST', [], true],
            'app origin fallback'          => ['POST', ['Origin' => 'https://2fauth.example.com'], true],
            'other scheme'                 => ['POST', ['Origin' => 'http://2fauth.example.com'], false],
            'other port'                   => ['POST', ['Origin' => 'https://2fauth.example.com:8443'], false],
            'lookalike host'               => ['POST', ['Origin' => 'https://2fauth.example.com.attacker.invalid'], false],
            'null origin'                  => ['POST', ['Origin' => 'null'], false],
            'empty origin'                 => ['POST', ['Origin' => ''], false],
            'origin with a path'           => ['POST', ['Origin' => 'https://ok.example.net/path'], false],
            'wildcard is ignored'          => ['POST', ['Origin' => $evil], false],
            'bearer token is no exemption' => ['POST', ['Origin' => $evil, 'Authorization' => 'Bearer foo'], false],
        ];
    }

    #[Test]
    #[DataProvider('requestProvider')]
    public function test_requests_are_filtered(string $method, array $headers, bool $allowed) : void
    {
        $this->assertSame($allowed ? 200 : 403, $this->runMiddleware($method, $headers)->getStatusCode());
    }

    #[Test]
    public function test_other_guards_are_not_concerned() : void
    {
        Config::set('auth.defaults.guard', 'web-guard');

        $this->assertSame(200, $this->runMiddleware('POST', ['Sec-Fetch-Site' => 'cross-site'])->getStatusCode());
    }

    #[Test]
    #[DataProvider('forgedRouteProvider')]
    public function test_api_routes_reject_forged_forms(string $method, string $uri) : void
    {
        // The middleware belongs to the api.v1 group and runs before authentication
        $this->call('POST', $uri, ['_method' => $method], [], [], [
            'HTTP_ORIGIN'         => 'https://attacker.invalid',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'CONTENT_TYPE'        => 'application/x-www-form-urlencoded',
        ])->assertForbidden()->assertExactJson(['message' => __('error.unauthorized')]);
    }

    #[Test]
    #[DataProvider('getRequestProvider')]
    public function test_get_routes_are_checked(string $uri, array $headers, bool $allowed) : void
    {
        $response = $this->call('GET', $uri, [], [], [], $headers);

        // Requests that pass are then rejected by the authentication layer, with another message
        $this->assertSame(! $allowed, $response->json('message') === __('error.unauthorized'));
    }

    /**
     * @return array<string, array{string, array<string, string>, bool}>
     */
    public static function getRequestProvider() : array
    {
        $routes = [
            'secrets' => '/api/v1/twofaccounts?withSecret=1',
            'hotp'    => '/api/v1/twofaccounts/1/otp',
            'count'   => '/api/v1/twofaccounts/count',
        ];
        $cases = [
            'cross-site'        => [['HTTP_SEC_FETCH_SITE' => 'cross-site'], false],
            'same-site'         => [['HTTP_SEC_FETCH_SITE' => 'same-site'], false],
            'foreign origin'    => [['HTTP_ORIGIN' => 'https://attacker.invalid'], false],
            'same-origin'       => [['HTTP_SEC_FETCH_SITE' => 'same-origin'], true],
            'no browser header' => [[], true],
        ];
        $provided = [];

        foreach ($routes as $routeName => $uri) {
            foreach ($cases as $caseName => [$headers, $allowed]) {
                $provided["$routeName, $caseName"] = [$uri, $headers, $allowed];
            }
        }

        return $provided;
    }

    #[Test]
    #[DataProvider('forgedWebRouteProvider')]
    public function test_behind_auth_web_routes_reject_cross_site_requests(string $method, string $uri) : void
    {
        $this->call($method, $uri, [], [], [], [
            'HTTP_ORIGIN'         => 'https://attacker.invalid',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ])->assertForbidden()->assertExactJson(['message' => __('error.unauthorized')]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function forgedWebRouteProvider() : array
    {
        return [
            'clear cache' => ['POST', '/system/clear-cache'],
            'test email'  => ['POST', '/system/test-email'],
            'infos'       => ['GET', '/system/infos'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function forgedRouteProvider() : array
    {
        return [
            'transfer'              => ['PATCH', '/api/v1/twofaccounts/1/owner'],
            'delete'                => ['DELETE', '/api/v1/twofaccounts'],
            'share'                 => ['POST', '/api/v1/twofaccounts/1/shares'],
            'promote'               => ['PATCH', '/api/v1/users/1/promote'],
            'setting'               => ['PUT', '/api/v1/settings/enableSharing'],
            'method spoofed as GET' => ['GET', '/api/v1/twofaccounts'],
        ];
    }

    /**
     * Runs the RejectCrossOriginProxyRequests middleware with the given method and headers.
     */
    private function runMiddleware(string $method, array $headers) : \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('/api/v1/twofaccounts', $method);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return (new RejectCrossOriginProxyRequests)->handle($request, fn () => response()->json());
    }
}