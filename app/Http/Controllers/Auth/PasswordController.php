<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmPasswordRequest;
use App\Http\Middleware\RequirePassword;
use App\Http\Requests\UserPatchPwdRequest;
use App\Services\Auth\BrowserApiTokenBinding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     *
     * @return JsonResponse
     */
    public function update(UserPatchPwdRequest $request, BrowserApiTokenBinding $binding)
    {
        $user      = $request->user();
        $validated = $request->validated();

        if ($user->isPasswordUsageForbidden()) {
            Log::notice('Password update rejected: external account from a sso provider');

            return response()->json(['message' => __('error.account_managed_by_external_provider')], 400);
        }

        if (! Hash::check($validated['currentPassword'], Auth::user()->password)) {
            Log::notice('Password update failed: wrong password provided');

            return response()->json(['message' => __('error.wrong_current_password')], 400);
        }

        if (! config('2fauth.config.isDemoApp')) {
            $user->update([
                'password' => Hash::make($validated['password']),
            ]);

            // Any pending reset token must not outlive the password rotation
            Password::broker()->deleteToken($user);
            $user->emailChangeRequest()->delete();

            // Other sessions must not survive the password rotation, but the current one must keep its API access
            Auth::logoutOtherDevices($validated['password']);
            $binding->refreshCookie($request);
            Log::info(sprintf('Password of user ID #%s updated', $user->id));
        }

        return response()->json(['message' => __('notification.password_successfully_changed')]);
    }

    /**
     * Tell whether a password confirmation is required to perform a sensitive action
     */
    public function confirmationStatus(Request $request, RequirePassword $requirePassword) : JsonResponse
    {
        return response()->json(['required' => $requirePassword->isConfirmationRequired($request)]);
    }

    /**
     * Confirm the user's password
     */
    public function confirm(ConfirmPasswordRequest $request) : JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->password, $user->password)) {
            Log::notice(sprintf('User #%s failed to confirm its password', $user->id));

            return response()->json(['message' => 'unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        $request->session()->passwordConfirmed();

        Log::info(sprintf('Password confirmed by user #%s', $user->id));

        return response()->json(['message' => __('password confirmed')]);
    }
}
