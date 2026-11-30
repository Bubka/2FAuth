<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserRegistrationService
{
    /**
     * Create a new user
     *
     * @param array $attributes
     * @return User
     */
    public function create(array $attributes): User
    {
        return DB::transaction(function () use ($attributes) {

            DB::table('application_locks')
                ->where('name', 'first_user_registration')
                ->lockForUpdate()
                ->first();

            $user = User::create($attributes);
            
            Log::info(sprintf('User ID #%s created', $user->id));

            $this->promoteFirstUserIfNecessary($user);

            return $user;
        });
    }

    /**
     * Promote the first user to administrator if necessary
     */
    private function promoteFirstUserIfNecessary(User $user): void
    {
        if (User::count() === 1) {
            $user->promoteToAdministrator();
            $user->save();

            Log::notice(sprintf('User ID #%s set as administrator', $user->id));
        }
    }
}
