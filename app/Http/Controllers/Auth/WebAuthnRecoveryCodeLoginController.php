<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Traits\HasAuthenticatedPayload;
use App\Http\Controllers\Controller;
use App\Http\Requests\WebauthnRecoveryCodeLoginRequest;
use App\Models\User;
use App\Notifications\WebauthnRecoveryCodeUsedNotification;
use App\Services\WebauthnRecoveryCodeService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Throwable;

class WebAuthnRecoveryCodeLoginController extends Controller
{
    use AuthenticatesUsers, HasAuthenticatedPayload;

    /**
     * The login throttle.
     *
     * @var int
     */
    protected $maxAttempts;

    /**
     * Sign the user in using one of its recovery codes.
     * Every failure gets the same answer, whether the account exists or not.
     */
    public function login(WebauthnRecoveryCodeLoginRequest $request, WebauthnRecoveryCodeService $recoveryCodes) : JsonResponse
    {
        Log::info(sprintf('User login via recovery code requested by %s from %s', var_export($request['email'], true), $request->ip()));

        $this->maxAttempts = config('auth.throttle.login');

        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            Log::notice(sprintf(
                '%s from %s locked-out, too many failed login attempts (using a recovery code)',
                var_export($request['email'], true),
                $request->ip()
            ));

            $seconds = $this->limiter()->availableIn($this->throttleKey($request));

            return response()->json(['message' => Lang::get('message.throttle', ['seconds' => $seconds])], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $user = User::where('email', strtolower($request->input('email')))->first();

        if ($user && Gate::forUser($user)->allows('manage-webauthn-credentials') && $recoveryCodes->consume($user, $request->input('recovery_code'))) {
            return $this->sendLoginResponse($request, $user, $recoveryCodes);
        }

        $this->incrementLoginAttempts($request);

        Log::notice(sprintf(
            'Failed login for %s from %s - Attemp %d/%d (using a recovery code)',
            var_export($request['email'], true),
            $request->ip(),
            $this->limiter()->attempts($this->throttleKey($request)),
            $this->maxAttempts()
        ));

        return response()->json(['message' => 'unauthorized'], Response::HTTP_UNAUTHORIZED);
    }

    /**
     * Open the session of the user
     */
    protected function sendLoginResponse(Request $request, User $user, WebauthnRecoveryCodeService $recoveryCodes) : JsonResponse
    {
        $this->clearLoginAttempts($request);

        $remaining = $recoveryCodes->remainingCount($user);

        if (filter_var($request->input('revokeAll', false), FILTER_VALIDATE_BOOLEAN)) {
            $user->flushCredentials();
            $user->revokePersonalAccessTokens();
            $user['preferences->useWebauthnOnly'] = false;
            $recoveryCodes->purge($user);
            $remaining = 0;

            Log::notice(sprintf('All security devices revoked while signing in with a recovery code for user ID #%s', $user->id));
        }

        $this->guard()->login($user);
        $request->session()->regenerate();

        // A recovery code is a strong proof of identity: the user must be able to
        // register a new security device without being asked for its password
        $request->session()->passwordConfirmed();

        $user->last_seen_at = Carbon::now()->format('Y-m-d H:i:s');
        $user->save();

        try {
            $user->notify((new WebauthnRecoveryCodeUsedNotification($remaining))->locale($user->preferredLocale() == 'browser' ? App::currentLocale() : $user->preferredLocale()));
        } catch (Throwable) {
            // Nothing to do here, LogNotificationListener will log error details
        }

        Log::info(sprintf('User ID #%s authenticated (using a recovery code, %d left)', $user->id, $remaining));

        return response()->json(array_merge(
            $this->authenticatedPayload('authenticated', $user),
            ['recovery' => true, 'remaining_recovery_codes' => $remaining]
        ), Response::HTTP_OK);
    }
}
