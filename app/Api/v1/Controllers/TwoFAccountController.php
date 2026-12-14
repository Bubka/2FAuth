<?php

namespace App\Api\v1\Controllers;

use App\Api\v1\Requests\ReorderRequest;
use App\Api\v1\Requests\TwoFAccountBatchRequest;
use App\Api\v1\Requests\TwoFAccountDynamicRequest;
use App\Api\v1\Requests\TwoFAccountExportRequest;
use App\Api\v1\Requests\TwoFAccountFavoriteRequest;
use App\Api\v1\Requests\TwoFAccountImportRequest;
use App\Api\v1\Requests\TwoFAccountIndexRequest;
use App\Api\v1\Requests\TwoFAccountStoreRequest;
use App\Api\v1\Requests\TwoFAccountTransferOwnershipRequest;
use App\Api\v1\Requests\TwoFAccountUpdateRequest;
use App\Api\v1\Requests\TwoFAccountUriRequest;
use App\Api\v1\Resources\OtpLogResource;
use App\Api\v1\Resources\TwoFAccountCollection;
use App\Api\v1\Resources\TwoFAccountExportCollection;
use App\Api\v1\Resources\TwoFAccountReadResource;
use App\Api\v1\Resources\TwoFAccountStoreResource;
use App\Events\OtpGenerated;
use App\Facades\Groups;
use App\Facades\Settings;
use App\Facades\TwoFAccounts;
use App\Helpers\Helpers;
use App\Http\Controllers\Controller;
use App\Models\TwoFAccount;
use App\Models\TwoFAccountShare;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class TwoFAccountController extends Controller
{
    /**
     * List all resources
     *
     * @return TwoFAccountCollection
     */
    public function index(TwoFAccountIndexRequest $request)
    {
        // Quick fix for #176
        if (Auth::getDefaultDriver() === 'reverse-proxy-guard' && User::count() === 1) {
            if (TwoFAccount::orphans()->exists()) {
                $twofaccounts = TwoFAccount::orphans()->get();
                TwoFAccounts::setUser($twofaccounts, $request->user());
            }
        }

        $validated                = $request->validated();
        $visibleTwoFAccountsQuery = TwoFAccount::visibleTo($request->user())->with([
            'groups' => function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            },
        ]);

        $twofaccounts = Arr::has($validated, 'ids')
            ? $visibleTwoFAccountsQuery->whereIn('id', Helpers::commaSeparatedToArray($validated['ids']))->get()
            : $visibleTwoFAccountsQuery->get();

        $sortedTwoFAccounts = TwoFAccounts::sortForUser($twofaccounts, $request->user());

        return new TwoFAccountCollection($sortedTwoFAccounts);
    }

    /**
     * Display a 2FA account
     *
     * @return TwoFAccountReadResource
     */
    public function show(Request $request, TwoFAccount $twofaccount)
    {
        $this->authorize('view', $twofaccount);

        $twofaccount->load([
            'groups' => function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            },
        ]);

        // $icon = $twofaccount->icon;
        // $iconRes = $twofaccount->icon()->get();

        return new TwoFAccountReadResource($twofaccount);
    }

    /**
     * Store a new 2FA account
     *
     * @return JsonResponse
     */
    public function store(TwoFAccountDynamicRequest $request)
    {
        $this->authorize('create', TwoFAccount::class);

        // Two possible cases :
        // - The most common case, an URI is provided by the QuickForm, thanks to a QR code live scan or file upload
        //     -> We use that URI to define the account
        // - The advanced form has been used and all individual parameters
        //     -> We use the parameters array to define the account

        $validated   = $request->validated();
        $twofaccount = new TwoFAccount;

        if (Arr::has($validated, 'uri')) {
            $twofaccount->fillWithURI($validated['uri'], Arr::get($validated, 'custom_otp') === TwoFAccount::STEAM_TOTP);
        } else {
            $twofaccount->fillWithOtpParameters($validated);
        }
        $request->user()->twofaccounts()->save($twofaccount);

        // Possible group association
        try {
            Groups::assign($twofaccount->id, $request->user(), Arr::get($validated, 'group_id', null));
        } catch (\Throwable $th) {
            // The group association might fail but we don't want the twofaccount
            // creation to be reverted so we do nothing here.
        }

        $twofaccount = $twofaccount->refresh()->load([
            'groups' => function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            },
        ]);

        return (new TwoFAccountReadResource($twofaccount))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update a 2FA account
     *
     * @return JsonResponse
     */
    public function update(TwoFAccountUpdateRequest $request, TwoFAccount $twofaccount)
    {
        $this->authorize('update', $twofaccount);

        $validated = $request->validated();

        $twofaccount->fillWithOtpParameters($validated, $twofaccount->icon && is_null(Arr::get($validated, 'icon', null)));

        DB::transaction(function () use ($request, $twofaccount) {
            $twofaccount->lockOwnership();
            $request->user()->twofaccounts()->save($twofaccount);
        });

        // Possible group change
        $groupId        = Arr::get($validated, 'group_id', null);
        $currentGroupId = $twofaccount->groupIdForUser($request->user());

        if ($currentGroupId != $groupId) {
            if ((int) $groupId === 0) {
                TwoFAccounts::withdraw($twofaccount->id, $request->user());
            } else {
                try {
                    Groups::assign($twofaccount->id, $request->user(), $groupId);
                } catch (ModelNotFoundException $exc) {
                    // The destination group no longer exists, the twofaccount is withdrawn
                    TwoFAccounts::withdraw($twofaccount->id, $request->user());
                }
            }
        }

        $twofaccount = $twofaccount->refresh()->load([
            'groups' => function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            },
        ]);

        return (new TwoFAccountReadResource($twofaccount))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Transfer ownership of a 2FA account.
     */
    public function transferOwnership(TwoFAccountTransferOwnershipRequest $request, TwoFAccount $twofaccount) : JsonResponse
    {
        $this->authorize('transferOwnership', $twofaccount);

        if (Auth::getDefaultDriver() !== 'reverse-proxy-guard' && ! $request->user()->isPasswordUsageForbidden() && ! Hash::check($request->confirm_password, $request->user()->password)) {
            return response()->json(['message' => 'unauthorized'], 401);
        }

        $oldOwnerId = $twofaccount->user_id;
        $newOwner   = User::findOrFail((int) $request->validated('new_owner_id'));

        TwoFAccounts::transferOwnership($twofaccount, $newOwner);

        Log::info(sprintf('Ownership of TwoFAccount ID #%s transferred from User ID #%s to User ID #%s by User ID #%s', $twofaccount->id, $oldOwnerId, $newOwner->id, $request->user()->id));

        return response()->json([
            'twofaccount_id' => $twofaccount->id,
            'owner_id'       => $newOwner->id,
        ], 200);
    }

    /**
     * Convert a migration resource to a valid TwoFAccounts collection
     *
     * @return JsonResponse|TwoFAccountCollection
     */
    public function migrate(TwoFAccountImportRequest $request)
    {
        $validated = $request->validated();

        if (Arr::has($validated, 'file')) {
            $migrationResource = $request->file('file');

            return $migrationResource instanceof UploadedFile
                ? new TwoFAccountCollection(TwoFAccounts::migrate($migrationResource->get()))
                : response()->json(['message' => __('error.file_upload_failed')], 500);
        } else {
            return new TwoFAccountCollection(TwoFAccounts::migrate($request->payload));
        }
    }

    /**
     * Save 2FA accounts order
     *
     * @return JsonResponse
     */
    public function reorder(ReorderRequest $request)
    {
        $validated = $request->validated();

        $twofaccounts = TwoFAccount::whereIn('id', $validated['orderedIds'])->get();
        $this->authorize('reorderEach', [new TwoFAccount, $twofaccounts]);

        TwoFAccounts::saveOrderForUser($request->user(), $validated['orderedIds']);
        $orderedIds = TwoFAccounts::orderedVisibleIdsForUser($request->user());

        return response()->json([
            'message'    => 'order saved',
            'orderedIds' => $orderedIds,
        ], 200);
    }

    /**
     * Preview account using an uri, without any db moves
     *
     * @return TwoFAccountStoreResource
     */
    public function preview(TwoFAccountUriRequest $request)
    {
        $twofaccount = new TwoFAccount;
        $twofaccount->fillWithURI($request->uri, $request->custom_otp === TwoFAccount::STEAM_TOTP);

        return new TwoFAccountStoreResource($twofaccount);
    }

    /**
     * Export accounts
     *
     * @return TwoFAccountExportCollection|JsonResponse
     */
    public function export(TwoFAccountExportRequest $request)
    {
        $validated = $request->validated();

        if ($this->tooManyIds($validated['ids'])) {
            return response()->json([
                'message' => 'bad request',
                'reason'  => [__('error.too_many_ids')],
            ], 400);
        }

        $twofaccounts = TwoFAccounts::export($validated['ids']);
        $this->authorize('viewEach', [new TwoFAccount, $twofaccounts]);

        return new TwoFAccountExportCollection($twofaccounts);
    }

    /**
     * Get a One-Time Password
     *
     * @param  string|null  $id
     * @return JsonResponse
     */
    public function otp(Request $request, $id = null)
    {
        $inputs             = $request->all();
        $isPersistedAccount = false;
        $isSharedAccess     = false;

        // The request input is the ID of an existing account
        if ($id) {
            $twofaccount        = TwoFAccount::findOrFail((int) $id);
            $isPersistedAccount = true;
            $isSharedAccess     = $request->user()->id !== $twofaccount->user_id;

            if ($isSharedAccess && ! Settings::get('enableSharing')) {
                return response()->json([
                    'message' => __('error.sharing_is_disabled'),
                ], 403);
            }

            $this->authorize('generateOtp', $twofaccount);
        }

        // The request input is an uri
        elseif ($request->has('uri')) {
            // return 404 if uri is provided with any parameter other than otp_type
            if ((count($inputs) == 2 && $request->missing('custom_otp')) || count($inputs) > 2) {
                return response()->json([
                    'message' => 'bad request',
                    'reason'  => ['uri' => __('validation.onlyCustomOtpWithUri')],
                ], 400);
            } else {
                $validatedData = $request->validate((new TwoFAccountUriRequest)->rules());
                $twofaccount   = new TwoFAccount;
                $twofaccount->fillWithURI($validatedData['uri'], Arr::get($validatedData, 'custom_otp') === TwoFAccount::STEAM_TOTP, true);
            }
        }

        // The request inputs should define an account
        else {
            $validatedData = $request->validate((new TwoFAccountStoreRequest)->rules());
            $twofaccount   = new TwoFAccount;
            $twofaccount->fillWithOtpParameters($validatedData, true);
        }

        if ($isPersistedAccount) {
            Log::info(sprintf('OTP requested by User ID #%s for TwoFAccount ID #%s owned by User ID #%s', $request->user()->id, $twofaccount->id, $twofaccount->user_id));
        }

        $otpDto = $twofaccount->getOtp();
        OtpGenerated::dispatch($twofaccount, $otpDto);

        return response()->json($otpDto, 200);
    }

    /**
     * Get otp generation logs
     *
     * @return AnonymousResourceCollection
     */
    public function otpLogs(Request $request, TwoFAccount $twofaccount)
    {
        $this->authorize('update', $twofaccount);

        // Here we purge the otp log.
        // Running the purge command when someone fetchs the otp log
        // is not very elegant but it's straitforward compared
        // to a scheduled task, and the delete query is light.
        // => To enhance.
        Artisan::call('2fauth:purge-otp-log');

        $validated = $this->validate($request, [
            'period' => 'sometimes|numeric',
            'limit'  => 'sometimes|numeric',
        ]);

        $otopLogQuery = $twofaccount->otpLogs()->with('requester', 'owner', 'twofaccount');

        if ($request->has('period')) {
            $otopLogQuery->ByPeriod($validated['period']);
        }

        $otpLogs = $request->has('limit')
            ? $otopLogQuery->limit($validated['limit'])->get()
            : $otopLogQuery->get();

        return OtpLogResource::collection($otpLogs);
    }

    /**
     * A simple and light method to get the account count.
     *
     * @return JsonResponse
     */
    public function count(Request $request)
    {
        $ownedCount                  = TwoFAccount::where('user_id', $request->user()->id)->count();
        $allUsersSharingScopeEnabled = Settings::get('enableAllUsersSharingScope');

        $sharedCount = Settings::get('enableSharing')
            ? TwoFAccount::query()
                ->where('user_id', '!=', $request->user()->id)
                ->whereHas('shares', function ($shareQuery) use ($request, $allUsersSharingScopeEnabled) {
                    $shareQuery->where(function ($scopeQuery) use ($request, $allUsersSharingScopeEnabled) {
                        $scopeQuery
                            ->where(function ($userScopeQuery) use ($request) {
                                $userScopeQuery
                                    ->where('scope', TwoFAccountShare::SCOPE_USER)
                                    ->where('shared_with_user_id', $request->user()->id);
                            });

                        if ($allUsersSharingScopeEnabled) {
                            $scopeQuery->orWhere('scope', TwoFAccountShare::SCOPE_ALL_USERS);
                        }
                    });
                })
                ->distinct('twofaccounts.id')
                ->count('twofaccounts.id')
            : 0;

        $totalCount = $ownedCount + $sharedCount;

        return response()->json([
            'owned'  => $ownedCount,
            'shared' => $sharedCount,
            'total'  => $totalCount,
        ], 200);
    }

    /**
     * Withdraw one or more accounts from their group
     *
     * @return JsonResponse
     */
    public function withdraw(TwoFAccountBatchRequest $request)
    {
        $validated = $request->validated();

        if ($this->tooManyIds($validated['ids'])) {
            return response()->json([
                'message' => 'bad request',
                'reason'  => [__('error.too_many_ids')],
            ], 400);
        }

        $ids          = Helpers::commaSeparatedToArray($validated['ids']);
        $twofaccounts = TwoFAccount::whereIn('id', $ids)->get();

        $this->authorize('assignToGroupEach', [new TwoFAccount, $twofaccounts]);

        TwoFAccounts::withdraw($ids, $request->user());

        return response()->json(['message' => 'accounts withdrawn'], 200);
    }

    /**
     * Set one account as favorite
     *
     * @return TwoFAccountReadResource
     */
    public function favorite(TwoFAccountFavoriteRequest $request, TwoFAccount $twofaccount)
    {
        $validated = $request->validated();

        $this->authorize('view', $twofaccount);

        TwoFAccounts::toggleFavorite($twofaccount->id, $validated['is_favorite'], $request->user());

        return new TwoFAccountReadResource($twofaccount);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return JsonResponse
     */
    public function destroy(TwoFAccount $twofaccount)
    {
        $this->authorize('delete', $twofaccount);

        DB::transaction(function () use ($twofaccount) {
            $twofaccount->lockOwnership();
            $twofaccount->delete();
        });

        return response()->json(null, 204);
    }

    /**
     * Remove the specified resources from storage.
     *
     * @return JsonResponse
     */
    public function batchDestroy(TwoFAccountBatchRequest $request)
    {
        $validated = $request->validated();

        if ($this->tooManyIds($validated['ids'])) {
            return response()->json([
                'message' => 'bad request',
                'reason'  => [__('error.too_many_ids')],
            ], 400);
        }

        $ids          = Helpers::commaSeparatedToArray($validated['ids']);
        $twofaccounts = TwoFAccount::whereIn('id', $ids)->get();

        $this->authorize('deleteEach', [new TwoFAccount, $twofaccounts]);

        DB::transaction(function () use ($twofaccounts, $validated) {
            $twofaccounts->each(fn (TwoFAccount $twofaccount) => $twofaccount->lockOwnership());
            TwoFAccounts::delete($validated['ids']);
        });

        return response()->json(null, 204);
    }

    /**
     * Checks ids length
     *
     * @param  string  $ids  comma-separated ids
     * @return bool whether or not the number of ids is acceptable
     */
    private function tooManyIds(string $ids) : bool
    {
        $arIds = explode(',', $ids, 100);
        $nb    = count($arIds);

        return $nb > 99 ? true : false;
    }
}
