<?php

namespace App\Http\Controllers\Auth;

use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebAuthnRecoveryRequestController extends Controller
{
    /**
     * Cancel the pending account recovery of the authenticated user.
     */
    public function destroy(Request $request, WebauthnCredentialBroker $broker) : JsonResponse
    {
        $broker->cancel($request->user());

        Log::notice(sprintf('Webauthn recovery cancelled by user ID #%s', $request->user()->id));

        return response()->json(null, 204);
    }
}
