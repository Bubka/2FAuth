<?php

namespace App\Http\Controllers;

use App\Events\ScanForNewReleaseCalled;
use App\Facades\Settings;
use App\Models\User;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Vite;

class SinglePageController extends Controller
{
    /**
     * return the main view
     *
     * @return View|Factory
     */
    public function index()
    {
        $appSettings = Settings::all();

        if ($appSettings['checkForUpdate'] == true) {
            event(new ScanForNewReleaseCalled);
        }

        // We only share necessary and acceptable values with the HTML front-end.
        // But all the property keys have to be pushed to init the appSetting store state correctly,
        // so we set most of them to null. They will be fed later, all of them for admins or partially (using
        // authenticatedPayload trait or UserResource class) for regular users.
        $settings = $appSettings->map(function (mixed $item, string $key) {
            return null;
        })->merge(Settings::forVisitor())->toJson();

        $proxyAuth           = config('auth.defaults.guard') === 'reverse-proxy-guard' ? true : false;
        $proxyLogoutUrl      = config('2fauth.config.proxyLogoutUrl') ? config('2fauth.config.proxyLogoutUrl') : false;
        $subdir              = config('2fauth.config.appSubdirectory') ? '/' . config('2fauth.config.appSubdirectory') : '';
        $defaultPreferences  = collect(config('2fauth.preferences')); /** @phpstan-ignore-line */
        $lockedPreferences   = collect(config('2fauth.lockedPreferences')); /** @phpstan-ignore-line */
        $isDemoApp           = config('2fauth.config.isDemoApp') ? 'true' : 'false';
        $isTestingApp        = config('2fauth.config.isTestingApp') ? 'true' : 'false';
        $lang                = App::getLocale();
        $locales             = collect(config('2fauth.locales'))->toJson(); /** @phpstan-ignore-line */
        $openidAuth          = config('services.openid.client_secret') ? true : false;
        $githubAuth          = config('services.github.client_secret') ? true : false;
        $installDocUrl       = config('2fauth.installDocUrl');
        $EmailDocUrl         = config('2fauth.enforceEmailVerificationDocUrl');
        $ssoDocUrl           = config('2fauth.ssoDocUrl');
        $ssoConversionDocUrl = config('2fauth.ssoConversionDocUrl');
        $exportSchemaUrl     = config('2fauth.exportSchemaUrl');

        $viewData = [
            'appSettings' => $settings,
            'appConfig'   => collect([
                'proxyAuth'      => $proxyAuth,
                'proxyLogoutUrl' => $proxyLogoutUrl,
                'emailVerificationEnforced' => User::isEmailVerificationEnforced(),
                'sso'            => [
                    'openid' => $openidAuth,
                    'github' => $githubAuth,
                ],
                'subdirectory' => $subdir,
            ])->toJson(),
            'urls' => collect([
                'installDocUrl'                  => $installDocUrl,
                'ssoDocUrl'                      => $ssoDocUrl,
                'ssoConversionDocUrl'            => $ssoConversionDocUrl,
                'exportSchemaUrl'                => $exportSchemaUrl,
                'enforceEmailVerificationDocUrl' => $EmailDocUrl,
            ]),
            'defaultPreferences' => $defaultPreferences,
            'lockedPreferences'  => $lockedPreferences,
            'subdirectory'       => $subdir,
            'isDemoApp'          => $isDemoApp,
            'isTestingApp'       => $isTestingApp,
            'lang'               => $lang,
            'locales'            => $locales,
        ];

        if (config('2fauth.config.contentSecurityPolicy')) {
            $viewData['cspNonce'] = Vite::cspNonce();
        }

        return view('landing')->with($viewData);
    }
}
