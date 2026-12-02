<?php

namespace Tests\Feature\Console;

use App\Console\Commands\SetAdminEmail;
use App\Facades\Settings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(SetAdminEmail::class)]
class SetAdminEmailTest extends FeatureTestCase
{
    private const NEW_EMAIL = 'recovered@example.org';

    protected function setUp() : void
    {
        parent::setUp();

        Settings::set('enableSso', false);
    }

    #[Test]
    public function test_command_sets_the_email_of_an_sso_administrator_found_by_id()
    {
        $user = User::factory()->ssoUser()->administrator()->create(['email' => '12345@github']);

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => self::NEW_EMAIL])
            ->assertSuccessful();

        $this->assertSame(self::NEW_EMAIL, $user->fresh()->email);
    }

    #[Test]
    public function test_command_fails_when_sso_is_enabled()
    {
        Settings::set('enableSso', true);

        $user = User::factory()->ssoUser()->administrator()->create(['email' => '12345@github']);

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => self::NEW_EMAIL])
            ->assertFailed();

        $this->assertSame('12345@github', $user->fresh()->email);
    }

    #[Test]
    public function test_command_finds_the_user_by_its_current_email()
    {
        $user = User::factory()->ssoUser()->administrator()->create(['email' => 'Old@example.org']);

        $this->artisan('2fauth:set-admin-email', ['user' => 'OLD@example.org', 'email' => self::NEW_EMAIL])
            ->assertSuccessful();

        $this->assertSame(self::NEW_EMAIL, $user->fresh()->email);
    }

    #[Test]
    public function test_command_fails_with_non_administrator_sso_account()
    {
        $user = User::factory()->ssoUser()->create(['email' => '12345@github']);

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => self::NEW_EMAIL])
            ->assertFailed();

        $this->assertSame('12345@github', $user->fresh()->email);
    }

    #[Test]
    public function test_command_fails_with_local_administrator_account()
    {
        $user = User::factory()->administrator()->create();

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => self::NEW_EMAIL])
            ->assertFailed();

        $this->assertNotSame(self::NEW_EMAIL, $user->fresh()->email);
    }

    #[Test]
    public function test_command_purges_pending_reset_tokens()
    {
        $user = User::factory()->ssoUser()->administrator()->create();
        Password::broker()->createToken($user);

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => self::NEW_EMAIL])
            ->assertSuccessful();

        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
    }

    #[Test]
    public function test_command_fails_with_unknown_user()
    {
        $this->artisan('2fauth:set-admin-email', ['user' => 9999, 'email' => self::NEW_EMAIL])
            ->assertFailed();
    }

    #[Test]
    public function test_command_fails_with_invalid_email()
    {
        $user = User::factory()->ssoUser()->administrator()->create();

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => 'not-an-email'])
            ->assertFailed();

        $this->assertSame($user->email, $user->fresh()->email);
    }

    #[Test]
    public function test_command_fails_with_email_used_by_another_user()
    {
        $user    = User::factory()->ssoUser()->administrator()->create();
        $another = User::factory()->create();

        $this->artisan('2fauth:set-admin-email', ['user' => $user->id, 'email' => $another->email])
            ->assertFailed();

        $this->assertNotSame($another->email, $user->fresh()->email);
    }
}
