<?php

namespace Tests;

use App\Facades\Groups;
use App\Models\Group;
use App\Models\TwoFAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;

abstract class FeatureTestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Refresh db only when test is using database transaction.
     */
    use LazilyRefreshDatabase;

    /**
     * Perform any work that should take place once the database has finished refreshing.
     *
     * @return void
     */
    protected function afterRefreshingDatabase()
    {
        //
    }

    /**
     * Enforce (or stop enforcing) the email verification.
     * It is driven by the ENFORCE_EMAIL_VERIFICATION env var, which is turned off for tests.
     */
    protected function enforceEmailVerification(bool $enforce = true) : void
    {
        config(['2fauth.config.enforceEmailVerification' => $enforce]);
    }

    /**
     * Mark the session as having just confirmed its password (see the password.confirm middleware).
     */
    protected function withPasswordConfirmed() : static
    {
        return $this->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /**
     * Issue a personal access token to the user and return the bearer value.
     */
    protected function createPersonalAccessToken(User $user) : string
    {
        $clients = app(ClientRepository::class);

        try {
            $clients->personalAccessClient($user->getProviderName());
        } catch (\RuntimeException) {
            $clients->createPersonalAccessGrantClient(config('app.name'), $user->getProviderName());
        }

        return $user->createToken('test')->accessToken;
    }

    /**
     * Say if the personal access token is still accepted by the API.
     */
    protected function personalAccessTokenIsAccepted(string $token) : bool
    {
        app('auth')->forgetGuards();

        return $this->withToken($token)->json('GET', '/api/v1/user')->getStatusCode() === 200;
    }

    /**
     * Create a TwoFAccount and assign it to the provided group for the owner.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function createTwofaccountInGroup(User $owner, Group $group, array $attributes = []) : TwoFAccount
    {
        unset($attributes['group_id']);

        $twofaccount = TwoFAccount::factory()
            ->for($owner)
            ->create($attributes);

        Groups::assign($twofaccount->id, $owner, $group);

        return $twofaccount->refresh();
    }

    /**
     * Register a security device for the user.
     */
    protected function registerSecurityDevice(User $user, string $id) : void
    {
        DB::table('webauthn_credentials')->insert([
            'id'                   => $id,
            'authenticatable_type' => User::class,
            'authenticatable_id'   => $user->id,
            'user_id'              => 'e8af6f703f8042aa91c30cf72289aa07',
            'counter'              => 0,
            'rp_id'                => 'http://localhost',
            'origin'               => 'http://localhost',
            'aaguid'               => '00000000-0000-0000-0000-000000000000',
            'attestation_format'   => 'none',
            'public_key'           => 'not-a-real-public-key',
            'updated_at'           => now(),
            'created_at'           => now(),
        ]);
    }
}
