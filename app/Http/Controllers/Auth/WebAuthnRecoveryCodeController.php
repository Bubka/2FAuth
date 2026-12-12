<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\WebauthnRecoveryCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class WebAuthnRecoveryCodeController extends Controller
{
    /**
     * Generate a new set of recovery codes, invalidating the previous one.
     */
    public function store(Request $request, WebauthnRecoveryCodeService $recoveryCodes) : JsonResponse
    {
        if (Gate::denies('manage-webauthn-credentials')) {
            throw new AccessDeniedHttpException(__('error.unsupported_with_sso_only'));
        }

        $user = $request->user();

        // Recovery codes are meaningless without any security device to recover
        abort_if(blank($user->webAuthnCredentials()->WhereEnabled()->get()), 422, __('error.no_security_device_registered'));

        $codes = $recoveryCodes->generateFor($user);

        Log::notice(sprintf('New set of Webauthn recovery codes generated for user ID #%s', $user->id));

        return response()->json(['codes' => $codes], 201);
    }

    /**
     * Revoke all the recovery codes of the user.
     * An account restricted to security devices cannot stay so without any way to recover it.
     */
    public function destroy(Request $request, WebauthnRecoveryCodeService $recoveryCodes) : JsonResponse
    {
        if (Gate::denies('manage-webauthn-credentials')) {
            throw new AccessDeniedHttpException(__('error.unsupported_with_sso_only'));
        }

        $user = $request->user();

        $recoveryCodes->purge($user);

        if ($user->usesWebauthnOnly()) {
            $user['preferences->useWebauthnOnly'] = false;
            $user->save();

            Log::notice(sprintf('No more Webauthn recovery code for user ID #%s, useWebauthnOnly user preference reset to false', $user->id));
        }

        Log::notice(sprintf('Webauthn recovery codes revoked by user ID #%s', $user->id));

        return response()->json(null, 204);
    }
}
