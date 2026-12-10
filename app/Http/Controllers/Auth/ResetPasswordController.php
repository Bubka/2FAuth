<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\BrowserApiTokenBinding;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords {
        reset as protected laravelUiReset;
        resetPassword as protected laravelUiResetPassword;
    }

    /**
     * Reset the user's password, unless the account is barred from using a local password
     *
     * @return JsonResponse|RedirectResponse
     */
    public function reset(Request $request)
    {
        $request->validate($this->rules(), $this->validationErrorMessages());

        $user = $this->broker()->getUser($this->credentials($request));

        if ($user?->isPasswordUsageForbidden()) {
            Log::notice(sprintf('Password reset rejected for user ID #%s: local password is not allowed for SSO accounts', $user->id));

            return $this->sendResetFailedResponse($request, Password::INVALID_TOKEN);
        }

        return $this->laravelUiReset($request);
    }

    /**
     * Reset the given user's password. The reset link having been received at the
     * address of the account, this address is now known as valid.
     *
     * @param  \Illuminate\Contracts\Auth\CanResetPassword  $user
     * @param  string  $password
     * @return void
     */
    protected function resetPassword($user, $password)
    {
        $this->laravelUiResetPassword($user, $password);

        // Other sessions must not survive the password rotation, but the current one must keep its API access
        Auth::logoutOtherDevices($password);
        app(BrowserApiTokenBinding::class)->refreshCookie(request());

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }
    }
}
