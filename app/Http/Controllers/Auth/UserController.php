<?php

namespace App\Http\Controllers\Auth;

use App\Api\v1\Resources\UserResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserDeleteRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Services\EmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Throwable;

class UserController extends Controller
{
    /**
     * Update the user's profile information.
     *
     * @return UserResource|JsonResponse
     */
    public function update(UserUpdateRequest $request, EmailChangeService $emailChangeService)
    {
        $user      = $request->user();
        $validated = $request->validated();

        $this->authorize('update', $user);

        if (Auth::getDefaultDriver() === 'reverse-proxy-guard' || $user->isPasswordUsageForbidden()) {
            Log::notice('Account update rejected: reverse-proxy-guard enabled or account from external sso provider');

            return response()->json(['message' => __('error.account_managed_by_external_provider')], 400);
        }

        if (! Hash::check($request->password, Auth::user()->password)) {
            Log::notice('Account update failed: wrong password provided');

            return response()->json(['message' => __('error.wrong_current_password')], 400);
        }

        if (! config('2fauth.config.isDemoApp')) {
            $user->update(['name' => $validated['name']]);

            if (strcasecmp($validated['email'], $user->email) !== 0) {
                if ($user->requiresEmailVerification()) {
                    try {
                        $emailChangeService->request($user, $validated['email']);
                    } catch (Throwable $e) {
                        Log::error($e->getMessage());

                        return response()->json(['message' => __('error.email_sending_failed')], 424);
                    }

                    // The current address of an unverified account may be a typo:
                    // it must not learn about the new one
                    if ($user->hasVerifiedEmail()) {
                        $emailChangeService->warnCurrentAddress($user, $validated['email']);
                    }
                } else {
                    $emailChangeService->replace($user, $validated['email'], null);
                }
            }
        }

        Log::info(sprintf('Account of user ID #%s updated', $user->id));

        return new UserResource($user);
    }

    /**
     * Delete the user's account.
     *
     * @return JsonResponse
     */
    public function delete(UserDeleteRequest $request)
    {
        $validated = $request->validated();
        $user      = Auth::user();

        if (! Hash::check($validated['password'], Auth::user()->password)) {
            return response()->json(['message' => __('error.wrong_current_password')], 400);
        }

        // This will delete the user and all its 2FAs & Groups thanks to the onCascadeDelete constrains.
        // Deletion will not be done (and returns False) if the user is the only existing admin (see UserObserver clas)
        return $user->delete() === false
            ? response()->json([
                'message' => __('error.cannot_delete_the_only_admin'),
            ], 400)
            : response()->json(null, 204);
    }
}
