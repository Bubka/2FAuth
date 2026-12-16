<?php

namespace App\Providers;

use App\Extensions\RemoteUserProvider;
use App\Extensions\WebauthnCredentialBroker;
use App\Extensions\WebauthnStrictOriginCheck;
use App\Extensions\WebauthnTwoFAuthUserProvider;
use App\Helpers\Helpers;
use App\Models\Group;
use App\Models\TwoFAccount;
use App\Models\User;
use App\Policies\GroupPolicy;
use App\Policies\TwoFAccountPolicy;
use App\Policies\UserPolicy;
use App\Services\Auth\ReverseProxyGuard;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laragear\WebAuthn\Assertion\Validator\AssertionValidator;
use Laragear\WebAuthn\Assertion\Validator\Pipes\CheckRelyingPartyIdContained as AssertionOriginCheck;
use Laragear\WebAuthn\Attestation\Validator\Pipes\CheckRelyingPartyIdContained as AttestationOriginCheck;
use Laragear\WebAuthn\Auth\WebAuthnUserProvider;
use RuntimeException;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        TwoFAccount::class => TwoFAccountPolicy::class,
        Group::class       => GroupPolicy::class,
        User::class        => UserPolicy::class,
    ];

    /**
     * Register the service provider.
     *
     *
     * @throws BindingResolutionException
     */
    public function register() : void
    {
        // Laragear accepts any child host of the relying party ID as a valid origin.
        // We swap its origin pipes for a strict one.
        $this->app->bind(AssertionOriginCheck::class, WebauthnStrictOriginCheck::class);
        $this->app->bind(AttestationOriginCheck::class, WebauthnStrictOriginCheck::class);

        $this->app->singleton(
            WebauthnCredentialBroker::class,
            static function ($app) {
                if (! $config = $app['config']['auth.passwords.webauthn']) {
                    throw new RuntimeException('You must set the [webauthn] key broker in [auth] config.');
                }

                $key = $app['config']['app.key'];

                if (Str::startsWith($key, 'base64:')) {
                    $key = base64_decode(substr($key, 7));
                }

                return new WebauthnCredentialBroker(
                    new DatabaseTokenRepository(
                        $app['db']->connection($config['connection'] ?? null),
                        $app['hash'],
                        $config['table'],
                        $key,
                        // A recovery link waits for the security delay then stays usable during the window
                        ((int) config('2fauth.webauthnRecovery.delayHours') + (int) config('2fauth.webauthnRecovery.windowHours')) * 3600,
                        $config['throttle'] ?? 0
                    ),
                    $app['auth']->createUserProvider($config['provider'] ?? null)
                );
            }
        );
    }

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        // Register a custom provider for reverse-proxy authentication
        Auth::provider('remote-user', function ($app, array $config) {
            // Return an instance of Illuminate\Contracts\Auth\UserProvider...

            return new RemoteUserProvider;
        });

        // Register a custom driver for reverse-proxy authentication
        Auth::extend('reverse-proxy', function ($app, string $name, array $config) {
            // Return an instance of Illuminate\Contracts\Auth\Guard...

            return new ReverseProxyGuard(Auth::createUserProvider($config['provider']));
        });

        // We use a custom user provider derivated from the Laragear\WebAuthn one to honor the "useWebauthnOnly" user option.
        // As this option is now available in the $user->preferences array it is no more possible to overload the $fallback
        // value here because $user is not available at registration.
        Auth::provider(
            'eloquent',
            static function (Application $app, array $config) : WebAuthnUserProvider {
                return new WebauthnTwoFAuthUserProvider(
                    $app->make('hash'),
                    $config['model'],
                    $app->make(AssertionValidator::class),
                    true
                );
            }
        );

        // Root reset links on APP_URL so a forged Host header cannot poison them
        ResetPassword::createUrlUsing(static function (mixed $notifiable, string $token) : string {
            return Helpers::appUrl(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
        });

        // Passport's own routes are disabled (see Passport::ignoreRoutes() in AppServiceProvider).
        // The Personal Access Tokens management routes are declared in /routes/web.php.
    }
}
