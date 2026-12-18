<?php

namespace App\Providers;

use App\Facades\Settings;
use App\Models\User;
use App\Rules\IsWithinHasherLimit;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\Console\ClientCommand;
use Laravel\Passport\Console\InstallCommand;
use Laravel\Passport\Console\KeysCommand;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Only the PAT management routes declared in routes/web.php are needed
        Passport::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Limited to 191 to prevent index length issue with MyISAM and utf8mb4_unicode_ci
        // when using WAMP (WAMP uses MyISAM as default engine in place of INNOdb)
        Schema::defaultStringLength(191);

        JsonResource::withoutWrapping();

        // Laravel only falls back to the fallback locale for PHP translation files: a dotted JSON key
        // missing from a locale file (e.g. a new string not yet translated) would be displayed as is.
        Lang::handleMissingKeysUsing(function (string $key, array $replace, ?string $locale) {
            $fallbackLocale = config('app.fallback_locale');

            return $locale === $fallbackLocale ? null : trans($key, $replace, $fallbackLocale);
        });

        Password::defaults(function () {
            $rule = Password::min(8)->rules([new IsWithinHasherLimit]);

            return Settings::get('enforceStrongPasswords')
                ? $rule->letters()->mixedCase()->numbers()->symbols()
                : $rule;
        });

        Passport::$clientUuids = false;

        $this->commands([
            InstallCommand::class,
            ClientCommand::class,
            KeysCommand::class,
        ]);

        Gate::define('manage-pat', function (User $user) {
            if ($user->isAdministrator()) {
                return true;
            }

            $useSsoOnly = Settings::get('useSsoOnly');

            return ($useSsoOnly && Settings::get('allowPatWhileSsoOnly')) || $useSsoOnly !== true;
        });

        Gate::define('manage-webauthn-credentials', function (User $user) {
            return ! Settings::get('useSsoOnly') || $user->isAdministrator();
        });
    }
}
