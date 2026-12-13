<?php

namespace Tests\Feature\Console;

use App\Console\Commands\SetSsoId;
use App\Models\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(SetSsoId::class)]
class SetSsoIdTest extends FeatureTestCase
{
    private const OLD_OAUTH_ID = 'alice';

    private const NEW_OAUTH_ID = 'Alice';

    #[Test]
    public function test_command_sets_the_oauth_id_of_an_sso_user_found_by_id()
    {
        $user = User::factory()->ssoUser()->create(['oauth_id' => self::OLD_OAUTH_ID]);

        $this->artisan('2fauth:set-sso-id', ['user' => $user->id, 'oauth_id' => self::NEW_OAUTH_ID])
            ->assertSuccessful();

        $this->assertSame(self::NEW_OAUTH_ID, $user->fresh()->oauth_id);
    }

    #[Test]
    public function test_command_finds_the_user_by_its_email()
    {
        $user = User::factory()->ssoUser()->create(['email' => 'alice@example.org', 'oauth_id' => self::OLD_OAUTH_ID]);

        $this->artisan('2fauth:set-sso-id', ['user' => 'ALICE@example.org', 'oauth_id' => self::NEW_OAUTH_ID])
            ->assertSuccessful();

        $this->assertSame(self::NEW_OAUTH_ID, $user->fresh()->oauth_id);
    }

    #[Test]
    public function test_command_fails_with_non_sso_account()
    {
        $user = User::factory()->create();

        $this->artisan('2fauth:set-sso-id', ['user' => $user->id, 'oauth_id' => self::NEW_OAUTH_ID])
            ->assertFailed();

        $this->assertNull($user->fresh()->oauth_id);
    }

    #[Test]
    public function test_command_fails_with_unknown_user()
    {
        $this->artisan('2fauth:set-sso-id', ['user' => 999999, 'oauth_id' => self::NEW_OAUTH_ID])
            ->expectsOutputToContain('User not found')
            ->assertFailed();
    }

    #[Test]
    public function test_command_fails_when_oauth_id_is_already_used_by_another_account()
    {
        User::factory()->ssoUser()->create(['oauth_id' => self::NEW_OAUTH_ID]);
        $user = User::factory()->ssoUser()->create(['oauth_id' => self::OLD_OAUTH_ID]);

        $this->artisan('2fauth:set-sso-id', ['user' => $user->id, 'oauth_id' => self::NEW_OAUTH_ID])
            ->assertFailed();

        $this->assertSame(self::OLD_OAUTH_ID, $user->fresh()->oauth_id);
    }

    #[Test]
    public function test_command_accepts_an_oauth_id_that_only_differs_by_case_from_another_account()
    {
        User::factory()->ssoUser()->create(['oauth_id' => self::OLD_OAUTH_ID]);
        $user = User::factory()->ssoUser()->create(['oauth_id' => 'bob']);

        $this->artisan('2fauth:set-sso-id', ['user' => $user->id, 'oauth_id' => self::NEW_OAUTH_ID])
            ->assertSuccessful();

        $this->assertSame(self::NEW_OAUTH_ID, $user->fresh()->oauth_id);
    }
}
