<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ListSsoUsers;
use App\Models\TwoFAccount;
use App\Models\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(ListSsoUsers::class)]
class ListSsoUsersTest extends FeatureTestCase
{
    #[Test]
    public function test_command_reports_when_no_sso_user_exists()
    {
        User::factory()->create();

        $this->artisan('2fauth:list-sso-users')
            ->expectsOutputToContain('No accounts linked to an SSO provider found')
            ->assertSuccessful();
    }

    #[Test]
    public function test_command_lists_sso_users_only()
    {
        $user = User::factory()->ssoUser()->create(['email' => 'sso@example.org', 'oauth_id' => 'AbC123']);
        TwoFAccount::factory()->count(2)->for($user)->create();
        User::factory()->create(['email' => 'local@example.org']);

        $this->artisan('2fauth:list-sso-users')
            ->expectsTable(
                ['ID', 'Name', 'Email', 'Provider', 'External account ID', '2FA items', 'Administrator', 'Created at', 'Last seen at'],
                [[$user->id, $user->name, 'sso@example.org', 'github', 'AbC123', 2, 'no', $user->created_at, $user->last_seen_at]]
            )
            ->assertSuccessful();
    }
}
