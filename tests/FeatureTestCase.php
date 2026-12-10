<?php

namespace Tests;

use App\Facades\Groups;
use App\Models\Group;
use App\Models\TwoFAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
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
}
