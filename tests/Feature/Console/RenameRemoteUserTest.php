<?php

namespace Tests\Feature\Console;

use App\Console\Commands\RenameRemoteUser;
use App\Extensions\RemoteUserProvider;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(RenameRemoteUser::class)]
class RenameRemoteUserTest extends FeatureTestCase
{
    private const OLD_NAME = 'old-remote-name';

    private const NEW_NAME = 'New-Remote-Name';

    protected function setUp() : void
    {
        parent::setUp();

        Config::set('auth.defaults.guard', 'reverse-proxy-guard');
    }

    #[Test]
    public function test_command_renames_the_user_and_its_generated_email()
    {
        $user = User::factory()->create(['name' => self::OLD_NAME, 'email' => self::OLD_NAME . '@remote']);

        $this->artisan('2fauth:rename-remote-user', ['user' => $user->id, 'name' => self::NEW_NAME])
            ->assertSuccessful();

        $this->assertSame(self::NEW_NAME, $user->fresh()->name);
        $this->assertSame(strtolower(self::NEW_NAME) . '@remote', $user->fresh()->email);
    }

    #[Test]
    public function test_command_keeps_the_email_provided_by_the_proxy()
    {
        $user = User::factory()->create(['name' => self::OLD_NAME, 'email' => 'john@example.org']);

        $this->artisan('2fauth:rename-remote-user', ['user' => 'john@example.org', 'name' => self::NEW_NAME])
            ->assertSuccessful();

        $this->assertSame(self::NEW_NAME, $user->fresh()->name);
        $this->assertSame('john@example.org', $user->fresh()->email);
    }

    #[Test]
    public function test_command_fails_when_the_guard_is_not_the_reverse_proxy_guard()
    {
        Config::set('auth.defaults.guard', 'web-guard');

        $user = User::factory()->create(['name' => self::OLD_NAME]);

        $this->artisan('2fauth:rename-remote-user', ['user' => $user->id, 'name' => self::NEW_NAME])
            ->assertFailed();

        $this->assertSame(self::OLD_NAME, $user->fresh()->name);
    }

    #[Test]
    public function test_command_fails_when_the_user_is_not_found()
    {
        $this->artisan('2fauth:rename-remote-user', ['user' => 999, 'name' => self::NEW_NAME])
            ->assertFailed();
    }

    #[Test]
    public function test_command_fails_when_the_name_is_too_long()
    {
        $user = User::factory()->create(['name' => self::OLD_NAME]);

        $this->artisan('2fauth:rename-remote-user', [
            'user' => $user->id,
            'name' => str_repeat('a', RemoteUserProvider::MAX_NAME_LENGTH + 1),
        ])->assertFailed();

        $this->assertSame(self::OLD_NAME, $user->fresh()->name);
    }

    #[Test]
    public function test_command_fails_when_the_name_is_empty()
    {
        $user = User::factory()->create(['name' => self::OLD_NAME]);

        $this->artisan('2fauth:rename-remote-user', ['user' => $user->id, 'name' => ' '])
            ->assertFailed();

        $this->assertSame(self::OLD_NAME, $user->fresh()->name);
    }

    #[Test]
    public function test_command_fails_when_the_name_is_used_by_another_user_whatever_the_case()
    {
        $user = User::factory()->create(['name' => self::OLD_NAME]);
        User::factory()->create(['name' => self::NEW_NAME]);

        $this->artisan('2fauth:rename-remote-user', ['user' => $user->id, 'name' => strtolower(self::NEW_NAME)])
            ->assertFailed();

        $this->assertSame(self::OLD_NAME, $user->fresh()->name);
    }

    #[Test]
    public function test_command_fails_when_the_generated_email_is_used_by_another_user()
    {
        $user = User::factory()->create(['name' => self::OLD_NAME, 'email' => self::OLD_NAME . '@remote']);
        User::factory()->create(['email' => strtolower(self::NEW_NAME) . '@remote']);

        $this->artisan('2fauth:rename-remote-user', ['user' => $user->id, 'name' => self::NEW_NAME])
            ->assertFailed();

        $this->assertSame(self::OLD_NAME, $user->fresh()->name);
    }
}
