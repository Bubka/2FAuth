<?php

namespace Tests;

use App\Facades\Groups;
use App\Facades\Settings;
use App\Models\Group;
use App\Models\TwoFAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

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
     * Enforcement is refused while no real mail delivery is configured, which is the case in tests.
     */
    protected function enforceEmailVerification(bool $enforce = true) : void
    {
        $mailer = config('mail.default');

        config(['mail.default' => 'smtp']);
        Settings::set('enforceEmailVerification', $enforce);
        config(['mail.default' => $mailer]);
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
