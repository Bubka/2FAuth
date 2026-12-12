<?php

namespace App\Api\v1\Controllers;

use App\Api\v1\Requests\SettingUpdateRequest;
use App\Api\v1\Resources\UserResource;
use App\Http\Controllers\Controller;
use App\Services\WebauthnRecoveryCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Get detailed information about the authenticated user
     *
     * @return UserResource|JsonResponse
     */
    public function show(Request $request)
    {
        return new UserResource($request->user());
    }

    /**
     * List all preferences
     *
     * @return JsonResponse
     */
    public function allPreferences(Request $request)
    {
        $preferences = $request->user()->preferences;
        $jsonPrefs   = collect([]);

        $preferences->each(function (mixed $item, string $key) use ($jsonPrefs) {
            $jsonPrefs->push([
                'key'    => $key,
                'value'  => $item,
                'locked' => in_array($key, config('2fauth.lockedPreferences')),
            ]);
        });

        return response()->json($jsonPrefs->all(), 200);
    }

    /**
     * Display a preference
     *
     * @return JsonResponse
     */
    public function showPreference(Request $request, string $preferenceName)
    {
        if (! Arr::exists($request->user()->preferences, $preferenceName)) {
            abort(404);
        }

        return response()->json([
            'key'    => $preferenceName,
            'value'  => $request->user()->preferences[$preferenceName],
            'locked' => in_array($preferenceName, config('2fauth.lockedPreferences')),
        ], 200);
    }

    /**
     * Save a preference
     *
     * @return JsonResponse
     */
    public function setPreference(SettingUpdateRequest $request, string $preferenceName, WebauthnRecoveryCodeService $recoveryCodes)
    {
        if (! Arr::exists($request->user()->preferences, $preferenceName)) {
            abort(404);
        }

        if (in_array($preferenceName, config('2fauth.lockedPreferences'))) {
            abort(403);
        }

        $validated = $request->validated();

        // Restricting the account to security devices without any way to recover it would be a trap
        if ($preferenceName === 'useWebauthnOnly' && filter_var($validated['value'], FILTER_VALIDATE_BOOLEAN)) {
            abort_if(
                blank($request->user()->webAuthnCredentials()->WhereEnabled()->get()) || $recoveryCodes->remainingCount($request->user()) === 0,
                422,
                __('error.webauthn_only_requires_recovery_codes')
            );
        }

        $request->user()['preferences->' . $preferenceName] = $validated['value'];
        $request->user()->save();

        Log::info(sprintf('User ID #%s changed its preference %s to %s', $request->user()->id, var_export($preferenceName, true), var_export($validated['value'], true)));

        return response()->json([
            'key'   => $preferenceName,
            'value' => $request->user()->preferences[$preferenceName],
        ], 201);
    }
}
