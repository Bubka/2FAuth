<?php

namespace App\Http\Controllers\Auth;

use App\Facades\Settings;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserRegistrationService;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;

class SocialiteController extends Controller
{
    /**
     * Redirect to the provider's authentication url
     *
     * @return \Symfony\Component\HttpFoundation\RedirectResponse|RedirectResponse
     */
    public function redirect(Request $request, string $driver)
    {
        // Generic SSO provider definition check
        if (! config('services.' . $driver . '.client_id') || ! config('services.' . $driver . '.client_secret')) {
            return redirect('/error?err=sso_bad_provider_setup');
        }

        // OpenID SSO provider definition check
        if ($driver == 'openid' && (! config('services.openid.token_url') || ! config('services.openid.authorize_url') || ! config('services.openid.userinfo_url'))) {
            return redirect('/error?err=sso_bad_provider_setup');
        }

        return Socialite::driver($driver)->redirect();
    }

    /**
     * Register (if needed) the user and authenticate him
     *
     * @return Redirector|RedirectResponse
     */
    public function callback(Request $request, string $driver)
    {
        try {
            /** @var TwoUser $socialiteUser */
            $socialiteUser = Socialite::driver($driver)->user();
        } catch (\Exception $e) {
            Log::error($e);

            return redirect('/error?err=sso_failed');
        }

        // Only an explicit "false" is rejected, because many providers do not send the claim at all.
        // Some providers send it as a string.
        $emailVerifiedClaim = $socialiteUser->getRaw()['email_verified'] ?? null;
        $emailVerified      = $emailVerifiedClaim === null
            ? null
            : filter_var($emailVerifiedClaim, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($emailVerified === false) {
            Log::notice(sprintf('SSO login rejected: the provider flags the email of external account "%s" as unverified', $socialiteUser->getId()));

            return redirect('/error?err=sso_email_not_verified');
        }

        $oauthId        = $socialiteUser->getId();
        $uniqueName     = $oauthId . '@' . $driver;
        $socialiteEmail = $socialiteUser->getEmail() ?? $uniqueName;
        $socialiteName  = ($socialiteUser->getNickname() ?? $socialiteUser->getName()) . ' (' . $uniqueName . ')';

        try {
            $user = DB::transaction(function () use ($oauthId, $driver, $socialiteEmail, $socialiteName) {
                // Serialize SSO registration and prevent concurrent account creation.
                DB::table('application_locks')
                    ->where('name', 'first_user_registration')
                    ->lockForUpdate()
                    ->first();

                // The OIDC subject is case-sensitive: the DB collation may fold the case, so the
                // exact match is enforced in PHP on the (few) candidates returned by the query.
                $user = User::query()
                    ->where(DB::raw('LOWER(oauth_id)'), strtolower($oauthId))
                    ->where(DB::raw('LOWER(oauth_provider)'), strtolower($driver))
                    ->get()
                    ->first(fn (User $candidate) => $candidate->oauth_id === strval($oauthId));

                if (! $user) {
                    // Check whether the email is already used.
                    if (DB::table('users')
                        ->where(DB::raw('LOWER(email)'), strtolower($socialiteEmail))
                        ->exists()) {
                        throw new \RuntimeException('sso_email_already_used');
                    }

                    if (User::count() > 0 && Settings::get('disableRegistration') && ! Settings::get('keepSsoRegistrationEnabled')) {
                        throw new \RuntimeException('sso_no_register');
                    }

                    $user = app(UserRegistrationService::class)->create([
                        'oauth_id'       => $oauthId,
                        'oauth_provider' => $driver,
                        'email'          => $socialiteEmail,
                        'name'           => $socialiteName,
                        'password'       => Hash::make(Str::random()),
                        'last_seen_at'   => Carbon::now()->format('Y-m-d H:i:s'),
                    ]);
                } else {
                    // Must happen first: tokens are indexed by the current email
                    /** @var PasswordBroker $broker*/
                    $broker = Password::broker();
                    $broker->deleteToken($user);

                    $user->email        = $socialiteEmail;
                    $user->name         = $socialiteName;
                    // Discard any password set while SSO was disabled (see 2fauth:reset-admin-password)
                    $user->password     = Hash::make(Str::random());
                    $user->last_seen_at = Carbon::now()->format('Y-m-d H:i:s');

                    $user->save();
                }

                return $user;
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'sso_email_already_used') {
                return redirect('/error?err=sso_email_already_used');
            }

            if ($e->getMessage() === 'sso_no_register') {
                return redirect('/error?err=sso_no_register');
            }

            Log::error($e);

            return redirect('/error?err=sso_failed');
        } catch (\Exception $e) {
            Log::error($e);

            return redirect('/error?err=sso_failed');
        }

        Auth::guard()->login($user);

        return redirect('/accounts');
    }
}
