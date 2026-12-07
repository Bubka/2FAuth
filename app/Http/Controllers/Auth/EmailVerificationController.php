<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class EmailVerificationController extends Controller
{
    /**
     * Send a new verification link to the current address of the user.
     */
    public function send(Request $request) : JsonResponse
    {
        $user = $request->user();

        if ($user->requiresEmailVerification() && ! $user->hasVerifiedEmail()) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $e) {
                Log::error($e->getMessage());

                return response()->json(['message' => __('error.email_sending_failed')], 424);
            }
        }

        return response()->json(null, 204);
    }
}
