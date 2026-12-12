<?php

namespace App\Http\Controllers\Auth;

use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Controller;
use App\Http\Requests\WebauthnRecoveryCancelRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class WebAuthnRecoveryCancelController extends Controller
{
    /**
     * Cancel a pending account recovery using the link received by email.
     * The answer is the same whatever the link designates.
     */
    public function cancel(WebauthnRecoveryCancelRequest $request, WebauthnCredentialBroker $broker) : JsonResponse
    {
        $credentials = $request->validated();
        $user        = $broker->getUser($credentials);

        if ($user instanceof User && $broker->tokenExists($user, $credentials['token'])) {
            $broker->cancel($user);

            Log::notice(sprintf('Webauthn recovery cancelled for user ID #%s using the emailed link', $user->id));
        }

        return response()->json(['message' => __('message.webauthn_recovery_cancelled')]);
    }
}
