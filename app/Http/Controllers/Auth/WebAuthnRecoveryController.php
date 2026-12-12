<?php

namespace App\Http\Controllers\Auth;

use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Controller;
use App\Http\Requests\WebauthnRecoveryRequest;
use App\Models\User;
use App\Notifications\WebauthnRecoveryCompletedNotification;
use App\Services\WebauthnRecoveryCodeService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laragear\WebAuthn\Assertion\Validator\AssertionValidator;
use Laragear\WebAuthn\Auth\WebAuthnUserProvider;
use Throwable;

class WebAuthnRecoveryController extends Controller
{
    use ResetsPasswords;

    /**
     * Let the user regain access to his account using email+password by resetting
     * the "use webauthn only" setting.
     *
     * @return RedirectResponse|JsonResponse
     *
     * @throws ValidationException
     */
    public function recover(WebauthnRecoveryRequest $request, WebauthnCredentialBroker $broker, WebauthnRecoveryCodeService $recoveryCodes)
    {
        $credentials = $request->validated();

        // The link is valid but the security delay may not have elapsed yet
        $user = $broker->getUser($credentials);

        if ($user instanceof User && $broker->tokenExists($user, $credentials['token'])) {
            $availableAt = $broker->availableAt($user);

            if ($availableAt?->isFuture()) {
                Log::notice(sprintf('Webauthn recovery attempted too early for user ID #%s', $user->id));

                return response()->json([
                    'message'      => __('message.webauthn_recovery_not_yet_available'),
                    'errors'       => ['token' => [__('message.webauthn_recovery_not_yet_available')]],
                    'available_at' => $availableAt->toIso8601String(),
                ], 422);
            }
        }

        $response = $broker->reset(
            $credentials,
            function ($user) use ($request, $recoveryCodes) {
                // The recovery restores the email+password login: not for accounts barred from using a password
                if ($user->isPasswordUsageForbidden()) {
                    throw new AuthenticationException;
                }

                // A link requested before the restriction was lifted must not work anymore
                if (! $user->usesWebauthnOnly()) {
                    throw new AuthenticationException;
                }

                // At this time, the WebAuthnUserProvider is already registered in the Laravel Service Container,
                // with a password_fallback value set using the useWebauthnOnly user setting (see AuthServiceProvider.php).
                // To ensure user login with email+pwd credentials, we replace the registered WebAuthnUserProvider instance
                // with a new instance configured with password_fallback On.
                $provider = new WebAuthnUserProvider(
                    app()->make('hash'),
                    User::class,
                    app()->make(AssertionValidator::class),
                    true,
                );

                Auth::setProvider($provider);

                if (Auth::attempt($request->only('email', 'password'))) {
                    if ($this->shouldRevokeAllCredentials($request)) {
                        $user->flushCredentials();
                    }

                    $user->revokePersonalAccessTokens();

                    if (! $user->hasVerifiedEmail()) {
                        $user->markEmailAsVerified();
                    }

                    $user['preferences->useWebauthnOnly'] = false;
                    $user->save();

                    // The codes issued for the former setup may have leaked, new ones will be issued with the new security device
                    $recoveryCodes->purge($user);

                    // The email, the delay and the password have proven the identity: no need to ask the password again
                    // to register the new security device
                    $request->session()->passwordConfirmed();

                    try {
                        $user->notify((new WebauthnRecoveryCompletedNotification)->locale($user->preferredLocale() == 'browser' ? App::currentLocale() : $user->preferredLocale()));
                    } catch (Throwable) {
                        // Nothing to do here, LogNotificationListener will log error details
                    }

                    Log::notice(sprintf('Legacy login restored for user ID #%s', $user->id));
                } else {
                    throw new AuthenticationException;
                }
            }
        );

        return $response === Password::PASSWORD_RESET
            ? $this->sendRecoveryResponse($request, $response)
            : $this->sendRecoveryFailedResponse($request, $response);
    }

    /**
     * Check if the user has set to revoke all credentials.
     *
     * @return bool|mixed
     */
    protected function shouldRevokeAllCredentials(WebauthnRecoveryRequest $request) : mixed
    {
        return filter_var($request->header('WebAuthn-Unique'), FILTER_VALIDATE_BOOLEAN)
            ?: $request->input('revokeAll', true);
    }

    /**
     * Get the response for a successful account recovery.
     */
    protected function sendRecoveryResponse(Request $request, string $response) : JsonResponse
    {
        return response()->json(['message' => __('message.webauthn_login_disabled')]);
    }

    /**
     * Get the response for a failed account recovery.
     *
     *
     * @throws ValidationException
     */
    protected function sendRecoveryFailedResponse(Request $request, string $response) : JsonResponse
    {
        switch ($response) {
            case Password::INVALID_TOKEN:
                throw ValidationException::withMessages(['token' => [__('message.invalid_reset_token')]]);
            default:
                throw ValidationException::withMessages(['email' => [trans($response)]]);
        }
    }
}
