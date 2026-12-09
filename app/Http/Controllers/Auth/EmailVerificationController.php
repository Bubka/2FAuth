<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use function Illuminate\Support\defer;
use Throwable;

class EmailVerificationController extends Controller
{
    /**
     * Number of new links an account can be sent through the public route during the decay period
     */
    public const RESEND_LIMIT_PER_ACCOUNT = 5;

    public const RESEND_DECAY_SECONDS = 60;

    /**
     * Verify the email address targeted by a signed link.
     * The link is bound to the user and to the address it has been sent to.
     */
    public function verify(Request $request, string $id, string $hash) : JsonResponse
    {
        $user = User::find($id);

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return response()->json(['message' => __('error.invalid_or_expired_link')], 403);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
            Log::info(sprintf('Email address of user ID #%s verified', $user->id));
        }

        return response()->json(null, 204);
    }

    /**
     * Send a new verification link from a link that may have expired, without any session.
     *
     * The answer is the same whatever the id and the hash designate, and the mail is sent after the
     * response, so nothing tells whether an account exists. The mail always goes to the address
     * of the account, never to one provided by the caller.
     */
    public function resend(string $id, string $hash) : JsonResponse
    {
        // Keyed on the requested id, before any lookup, so the limit tells nothing about the accounts
        $allowed = RateLimiter::attempt('verification-resend:' . $id, self::RESEND_LIMIT_PER_ACCOUNT, fn () => true, self::RESEND_DECAY_SECONDS);

        if (! $allowed) {
            return response()->json(['message' => __('passwords.throttled')], 429);
        }

        $user = User::find($id);

        if ($user && hash_equals(sha1($user->getEmailForVerification()), $hash) && $user->requiresEmailVerification() && ! $user->hasVerifiedEmail()) {
            defer(function () use ($user) {
                try {
                    $user->sendEmailVerificationNotification();
                } catch (Throwable $e) {
                    Log::error($e->getMessage());
                }
            });
        }

        return response()->json(null, 204);
    }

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
