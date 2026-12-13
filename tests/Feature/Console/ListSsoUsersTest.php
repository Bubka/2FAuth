<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ListSsoUsers;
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
        User::factory()->create(['email' => 'local@example.org']);

        $this->artisan('2fauth:list-sso-users')
            ->expectsTable(
                ['ID', 'Name', 'Email', 'Provider', 'External account ID', 'Administrator', 'Last seen at'],
                [[$user->id, $user->name, 'sso@example.org', 'github', 'AbC123', 'no', $user->last_seen_at]]
            )
            ->assertSuccessful();
    }
}
