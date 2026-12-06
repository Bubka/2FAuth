<?php

namespace App\Http\Controllers\Auth;

use App\Facades\Settings;
use App\Http\Controllers\Auth\Traits\HasAuthenticatedPayload;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserStoreRequest;
use App\Models\User;
use App\Services\UserRegistrationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use HasAuthenticatedPayload, RegistersUsers;

    /**
     * Handle a registration request for the application.
     *
     * @return JsonResponse
     */
    public function register(UserStoreRequest $request)
    {
        if (Settings::get('disableRegistration') == true) {
            return response()->json(['message' => 'forbidden'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validated();

        $user = app(UserRegistrationService::class)->create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        try {
            event(new Registered($user));
        } catch (\Throwable $e) {
            Log::error($e->getMessage());
        }

        $this->guard()->login($user);
        /**
         * @var User|null
         */
        $user = $this->guard()->user();

        return response()->json($this->authenticatedPayload('account created', $user), 201);
    }
}
