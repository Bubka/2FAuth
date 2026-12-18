<?php

namespace App\Api\v1\Controllers;

use App\Api\v1\Requests\UserManagerEmailRequest;
use App\Api\v1\Requests\UserManagerPromoteRequest;
use App\Api\v1\Requests\UserManagerSsoIdRequest;
use App\Api\v1\Requests\UserManagerStoreRequest;
use App\Api\v1\Resources\UserAuthenticationResource;
use App\Api\v1\Resources\UserManagerResource;
use App\Facades\Settings;
use App\Helpers\Helpers;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailChangeService;
use App\Services\WebauthnRecoveryCodeService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Laravel\Passport\TokenRepository;
use Throwable;

class UserManagerController extends Controller
{
    /**
     * Display all users.
     *
     * @return AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        return UserManagerResource::collection(User::withCount('twofaccounts')->get());
    }

    /**
     * Get a user
     *
     * @return UserManagerResource
     */
    public function show(User $user)
    {
        $this->authorize('view', $user);

        return new UserManagerResource($user->loadCount('twofaccounts'));
    }

    /**
     * Reset user's password
     *
     * @return JsonResponse
     */
    public function resetPassword(Request $request, User $user)
    {
        Log::info(sprintf('Password reset for User ID #%s requested by User ID #%s', $user->id, $request->user()->id));

        $this->authorize('update', $user);

        // No link would be sent to this account, so do not replace its password either
        if ($user->isSsoAccount()) {
            Log::notice(sprintf('Password reset for User ID #%s rejected: local password is not allowed for SSO accounts', $user->id));

            return response()->json([
                'message' => 'bad request',
                'reason'  => __('error.no_pwd_reset_for_this_user_type'),
            ], 400);
        }

        $credentials = [
            'token'    => $this->broker()->createToken($user),
            'email'    => $user->email,
            'password' => $user->password,
        ];

        $response = $this->broker()->reset(
            $credentials, function ($user) {
                $user->resetPassword();
                $user->save();
            }
        );

        if ($response == Password::PASSWORD_RESET) {
            Log::info(sprintf('Temporary password set for User ID #%s', $user->id));

            $response = $this->broker()->sendResetLink(
                ['email' => $credentials['email']]
            );
        } else {
            return response()->json([
                'message' => 'bad request',
                'reason'  => is_string($response) ? __($response) : __('error.no_pwd_reset_for_this_user_type'),
            ], 400);
        }

        return $response == Password::RESET_LINK_SENT
                    ? new UserManagerResource($user)
                    : response()->json([
                        'message' => 'bad request',
                        'reason'  => __($response),
                    ], 400);
    }

    /**
     * Generate a link letting an SSO user turn its account into a local account
     *
     * The admin is in charge of handing the link over to the user.
     *
     * @return JsonResponse
     */
    public function createSsoConversionLink(Request $request, User $user)
    {
        $this->authorize('update', $user);

        // SSO administrators are recovered from the console only
        if (! $user->isSsoAccount() || $user->isAdministrator()) {
            Log::notice(sprintf('SSO conversion link for User ID #%s rejected: not a non-admin SSO account', $user->id));

            return response()->json([
                'message' => 'bad request',
                'reason'  => __('error.cannot_convert_this_account'),
            ], 400);
        }

        // The broker deletes the previous token then inserts the new one: serialize concurrent requests
        // for the same user to guarantee that a single link stays valid
        $token = DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first();

            $broker = Password::broker('sso-conversion');
            // No scheduled task purges this table: drop the expired links on the fly
            $broker->getRepository()->deleteExpired();

            return $broker->createToken($user);
        });

        Log::notice(sprintf('SSO conversion link generated for User ID #%s by User ID #%s', $user->id, $request->user()->id));

        return response()->json([
            'link' => Helpers::appUrl(route('user.sso.convert', array_filter([
                'token'       => $token,
                'email'       => $user->getEmailForPasswordReset(),
                // The email is a placeholder built from the provider ID when the SSO provider did not give one
                'placeholder' => strcasecmp($user->email, $user->oauth_id . '@' . $user->oauth_provider) === 0 ? 1 : null,
            ]), false)),
            'expires_in' => (int) config('auth.passwords.sso-conversion.expire'),
        ]);
    }

    /**
     * Set the external account ID of a non-administrator SSO account
     *
     * SSO administrators are recovered from the console only.
     *
     * @return UserManagerResource|JsonResponse
     */
    public function updateSsoId(UserManagerSsoIdRequest $request, User $user)
    {
        $this->authorize('update', $user);

        if (! $user->isSsoAccount() || $user->isAdministrator()) {
            Log::notice(sprintf('SSO ID update for User ID #%s rejected: not a non-admin SSO account', $user->id));

            return response()->json([
                'message' => 'bad request',
                'reason'  => __('error.cannot_edit_this_account'),
            ], 400);
        }

        $user->oauth_id = $request->validated('oauth_id');
        $user->save();

        Log::notice(sprintf('External account ID of User ID #%s changed by User ID #%s', $user->id, $request->user()->id));

        return new UserManagerResource($user);
    }

    /**
     * Replace the email address of a local non-administrator account
     *
     * - An address that only differs by case from the current one is normalized right away, whatever the
     *   enforcement of the email verification: the mailbox is the same, so the verification is kept.
     * - Any other address replaces the current one right away and is considered unverified. When the email
     *   verification is enforced, a verification link is sent to it. The email change process is not used:
     *   it needs a session opened with the current address, which an administrator may be fixing precisely
     *   because the user cannot sign in with it (e.g. its case-variant is used by another account).
     *
     * Administrators are managed from the console, SSO accounts and auth proxy users have no email of their own.
     *
     * @return UserManagerResource|JsonResponse
     */
    public function updateEmail(UserManagerEmailRequest $request, User $user, EmailChangeService $emailChangeService)
    {
        $this->authorize('update', $user);

        if ($user->isSsoAccount() || $user->isAdministrator() || Auth::getDefaultDriver() === 'reverse-proxy-guard') {
            Log::notice(sprintf('Email update for User ID #%s rejected: not a local non-admin account or auth proxy enabled', $user->id));

            return response()->json([
                'message' => 'bad request',
                'reason'  => __('error.cannot_edit_this_account_email'),
            ], 400);
        }

        $email = $request->validated('email');

        if ($email !== $user->email) {
            if (strcasecmp($email, $user->email) === 0) {
                $mode = 'normalization';
                $emailChangeService->normalizeCase($user);
            } else {
                $mode = 'replacement';
                $emailChangeService->replace($user, $email, null);
            }

            Log::notice(sprintf('Email address of User ID #%s updated by User ID #%s (%s)', $user->id, $request->user()->id, $mode));

            if ($mode === 'replacement' && $user->requiresEmailVerification()) {
                try {
                    // The current address is not warned: the change is made by an administrator, not by the user
                    $user->sendEmailVerificationNotification();
                } catch (Throwable $e) {
                    Log::error($e->getMessage());

                    // The address is already replaced, the user can ask for a new link from the verification page
                    return response()->json(['message' => __('error.email_replaced_but_verification_mail_failed')], 424);
                }
            }
        }

        return new UserManagerResource($user->refresh());
    }

    /**
     * Send a verification link to the email address of an unverified account
     *
     * The link always goes to the current address of the account. Unlike the automatic sendings,
     * it is not held back by the cooldown: the administrator explicitly asks for it.
     *
     * @return JsonResponse
     */
    public function sendVerificationLink(Request $request, User $user)
    {
        $this->authorize('update', $user);

        if (! $user->requiresEmailVerification() || $user->hasVerifiedEmail()) {
            Log::notice(sprintf('Verification link for User ID #%s not sent: no verification pending for this account', $user->id));

            return response()->json([
                'message' => 'bad request',
                'reason'  => __('error.no_email_verification_pending'),
            ], 400);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            Log::error($e->getMessage());

            return response()->json(['message' => __('error.email_sending_failed')], 424);
        }

        Log::info(sprintf('Verification link of User ID #%s sent on request of User ID #%s', $user->id, $request->user()->id));

        return response()->json(null, 204);
    }

    /**
     * Store a newly created user in storage.
     *
     * @return JsonResponse
     */
    public function store(UserManagerStoreRequest $request)
    {
        $this->authorize('create', User::class);

        $validated = $request->validated();

        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        Log::info(sprintf('User ID #%s created by user ID #%s', $user->id, $request->user()->id));

        if ($validated['is_admin']) {
            if ($user->promoteToAdministrator()) {
                $user->save();
                Log::notice(sprintf('User ID #%s set as administrator at creation by user ID #%s', $user->id, $request->user()->id));
            }
        }

        $user->refresh();

        try {
            event(new Registered($user));
        } catch (Throwable $e) {
            Log::error($e->getMessage());
        }

        return (new UserManagerResource($user))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Purge user's PATs.
     *
     * @return JsonResponse
     */
    public function revokePATs(Request $request, User $user, TokenRepository $tokenRepository)
    {
        Log::info(sprintf('Deletion of all personal access tokens for User ID #%s requested by User ID #%s', $user->id, $request->user()->id));

        $this->authorize('update', $user);

        $user->revokePersonalAccessTokens();

        Log::info(sprintf('All personal access tokens for User ID #%s have been revoked', $user->id));

        return response()->json(null, 204);
    }

    /**
     * Purge user's webauthn credentials.
     *
     * @return JsonResponse
     */
    public function revokeWebauthnCredentials(Request $request, User $user)
    {
        Log::info(sprintf('Deletion of all security devices for User ID #%s requested by User ID #%s', $user->id, $request->user()->id));

        $this->authorize('update', $user);

        $user->flushCredentials();

        // WebauthnOnly user options need to be reset to prevent impossible login when
        // no more registered device exists.
        // See #110
        if (blank($user->webAuthnCredentials()->WhereEnabled()->get())) {
            $user['preferences->useWebauthnOnly'] = false;
            $user->save();
            Log::notice(sprintf('No more Webauthn credential for user ID #%s, useWebauthnOnly user preference reset to false', $user->id));
        }

        // Recovery codes only make sense while a security device remains
        app(WebauthnRecoveryCodeService::class)->purgeIfNoCredentialLeft($user);

        Log::info(sprintf('All security devices for User ID #%s have been revoked', $user->id));

        return response()->json(null, 204);
    }

    /**
     * Remove the specified user from storage.
     *
     * @return JsonResponse
     */
    public function destroy(Request $request, User $user)
    {
        $this->authorize('delete', $user);

        // This will delete the user and all its 2FAs & Groups thanks to the onCascadeDelete constrains.
        // Deletion will not be done (and returns False) if the user is the only existing admin (see UserObserver clas)
        return $user->delete() === false
            ? response()->json([
                'message' => __('error.cannot_delete_the_only_admin'),
            ], 403)
            : response()->json(null, 204);
    }

    /**
     * Promote (or demote) a user
     *
     * @return UserManagerResource|JsonResponse
     */
    public function promote(UserManagerPromoteRequest $request, User $user)
    {
        $this->authorize('promote', $user);

        // An SSO account has no local password while SSO is disabled: it would become an administrator
        // with no way to sign in except the console
        if ($request->validated('is_admin') && ! $user->isAdministrator() && $user->isSsoAccount() && ! Settings::get('enableSso')) {
            Log::notice(sprintf('Promotion of SSO User ID #%s rejected while SSO is disabled', $user->id));

            return response()->json([
                'message' => __('error.cannot_promote_sso_account_while_sso_disabled'),
            ], 403);
        }

        if ($user->promoteToAdministrator($request->validated('is_admin'))) {
            $user->save();
            Log::info(sprintf('User ID #%s set is_admin=%s for User ID #%s', $request->user()->id, $user->isAdministrator(), $user->id));

            return new UserManagerResource($user);
        }

        return response()->json([
            'message' => __('error.cannot_demote_the_only_admin'),
        ], 403);
    }

    /**
     * Get the user's authentication logs
     *
     * @return AnonymousResourceCollection
     */
    public function authentications(Request $request, User $user)
    {
        $this->authorize('view', $user);

        // Here we purge the authentication log.
        // Running the purge command when someone fetchs the auth log
        // is not very elegant but it's straitforward compared
        // to a scheduled task, and the delete query is light.
        // => To enhance.
        Artisan::call('2fauth:purge-auth-log');

        $validated = $this->validate($request, [
            'period' => 'sometimes|numeric',
            'limit'  => 'sometimes|numeric',
        ]);

        $authentications = $request->has('period') ? $user->authenticationsByPeriod($validated['period']) : $user->authentications;
        $authentications = $request->has('limit') ? $authentications->take($validated['limit']) : $authentications;

        return UserAuthenticationResource::collection($authentications);
    }

    /**
     * Get the broker to be used during password reset.
     *
     * @return PasswordBroker|\Illuminate\Auth\Passwords\PasswordBroker
     */
    protected function broker()
    {
        return Password::broker();
    }
}
