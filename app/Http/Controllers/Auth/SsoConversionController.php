<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\SsoConversionRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SsoConversionController extends Controller
{
    /**
     * Turn an SSO account into a local account using a link issued by an administrator
     *
     * @return JsonResponse
     *
     * @throws ValidationException
     */
    public function convert(SsoConversionRequest $request)
    {
        $broker = Password::broker('sso-conversion');
        $user   = $broker->getUser(['email' => $request->validated('current_email')]);

        // Same error whatever is wrong to not leak anything about the account
        if (! $user instanceof User || ! $user->isSsoAccount() || $user->isAdministrator() || ! $broker->tokenExists($user, $request->validated('token'))) {
            Log::notice('SSO conversion rejected: invalid link or ineligible account');

            throw ValidationException::withMessages(['token' => [__('message.invalid_conversion_link')]]);
        }

        $email = strtolower($request->validated('email'));

        $request->merge(['email' => $email]);
        $request->validate(['email' => [Rule::unique('users', 'email')->ignore($user->id)]]);

        try {
            DB::transaction(function () use ($user, $email, $request, $broker) {
                // Must happen first: the token is indexed by the current email
                $broker->deleteToken($user);

                $user->email          = $email;
                $user->password       = Hash::make($request->validated('password'));
                $user->oauth_id       = null;
                $user->oauth_provider = null;
                $user->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => 'email'])]]);
        }

        event(new PasswordReset($user));

        Log::notice(sprintf('User ID #%s converted to a local account', $user->id));

        return response()->json(['message' => __('message.account_converted_to_local')]);
    }
}
