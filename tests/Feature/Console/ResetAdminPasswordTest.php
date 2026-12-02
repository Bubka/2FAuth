<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ResetAdminPassword;
use App\Facades\Settings;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(ResetAdminPassword::class)]
class ResetAdminPasswordTest extends FeatureTestCase
{
    protected function setUp() : void
    {
        parent::setUp();

        Settings::set('enableSso', false);
    }

    #[Test]
    public function test_command_outputs_a_reset_link_that_resets_the_password_of_an_sso_administrator()
    {
        Notification::fake();

        $user = User::factory()->ssoUser()->administrator()->create(['email' => 'real@example.org']);

        $this->assertSame(0, Artisan::call('2fauth:reset-admin-password', ['user' => $user->email]));
        $this->assertSame(1, preg_match('/token=([^&\s]+)/', Artisan::output(), $matches));

        Notification::assertNothingSent();

        $this->json('POST', '/user/password/reset', [
            'email'                 => $user->email,
            'password'              => 'newpassword',
            'password_confirmation' => 'newpassword',
            'token'                 => $matches[1],
        ])->assertOk();

        $this->assertTrue(Hash::check('newpassword', $user->fresh()->password));
    }

    #[Test]
    public function test_command_fails_when_sso_is_enabled()
    {
        Settings::set('enableSso', true);

        $user = User::factory()->ssoUser()->administrator()->create(['email' => 'real@example.org']);

        $this->artisan('2fauth:reset-admin-password', ['user' => $user->id])
            ->assertFailed();

        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
    }

    #[Test]
    public function test_command_fails_with_non_administrator_sso_account()
    {
        $user = User::factory()->ssoUser()->create(['email' => 'real@example.org']);

        $this->artisan('2fauth:reset-admin-password', ['user' => $user->id])
            ->assertFailed();

        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
    }

    #[Test]
    public function test_command_fails_with_local_administrator_account()
    {
        $user = User::factory()->administrator()->create();

        $this->artisan('2fauth:reset-admin-password', ['user' => $user->id])
            ->assertFailed();

        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
    }

    #[Test]
    public function test_command_fails_when_email_is_a_placeholder()
    {
        $user = User::factory()->ssoUser()->administrator()->create(['oauth_id' => '12345', 'email' => '12345@github']);

        $this->artisan('2fauth:reset-admin-password', ['user' => $user->id])
            ->assertFailed();

        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
    }

    #[Test]
    public function test_command_fails_with_unknown_user()
    {
        $this->artisan('2fauth:reset-admin-password', ['user' => 9999])
            ->assertFailed();
    }
}
