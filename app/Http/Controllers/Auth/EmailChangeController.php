<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class EmailChangeController extends Controller
{
    /**
     * Confirm the email change
     */
    public function confirm(Request $request, EmailChangeService $emailChangeService) : JsonResponse
    {
        $validated = $request->validate(['token' => 'required|string']);

        return $emailChangeService->confirm($request->user(), $validated['token'])
            ? response()->json(['email' => $request->user()->email])
            : response()->json(['message' => __('error.invalid_or_expired_link')], 400);
    }

    /**
     * Resend the email change confirmation notification.
     */
    public function resend(Request $request, EmailChangeService $emailChangeService) : JsonResponse
    {
        $pending = $request->user()->emailChangeRequest()->firstOrFail();

        try {
            $emailChangeService->request($request->user(), $pending->email);
        } catch (Throwable $e) {
            Log::error($e->getMessage());

            return response()->json(['message' => __('error.email_sending_failed')], 424);
        }

        return response()->json(null, 204);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request) : JsonResponse
    {
        $request->user()->emailChangeRequest()->delete();

        return response()->json(null, 204);
    }
}
