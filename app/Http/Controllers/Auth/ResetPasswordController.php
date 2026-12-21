<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\BrowserApiTokenBinding;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules;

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
        rules as protected laravelUiRules;
    }

    /**
     * Get the password reset validation rules.
     *
     * @return array<string, mixed>
     */
    protected function rules()
    {
        return array_merge($this->laravelUiRules(), [
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);
    }

    /**
     * Reset the user's password, unless the account is barred from using a local password
     * or restricted to security devices (the mailbox alone must not set a password for those)
     *
     * @return JsonResponse|RedirectResponse
     */
    public function reset(Request $request)
    {
        $request->validate($this->rules(), $this->validationErrorMessages());

        /**
         * @var PasswordBroker $broker
         */
        $broker = $this->broker();

        /**
         * @var User|null $user
         */
        $user = $broker->getUser($this->credentials($request));

        if ($user?->isPasswordUsageForbidden()) {
            Log::notice(sprintf('Password reset rejected for user ID #%s: local password is not allowed for SSO accounts', $user->id));

            return $this->sendResetFailedResponse($request, Password::INVALID_TOKEN);
        }

        if ($user instanceof User && $user->usesWebauthnOnly()) {
            Log::notice(sprintf('Password reset rejected for user ID #%s: the account is restricted to security devices', $user->id));

            return $this->sendResetFailedResponse($request, Password::INVALID_TOKEN);
        }

        return $this->laravelUiReset($request);
    }

    /**
     * Reset the given user's password. The reset link having been received at the
     * address of the account, this address is now known as valid.
     */
    protected function resetPassword(User $user, string $password) : void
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
