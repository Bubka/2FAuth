<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ResetUserPassword;
use App\Facades\Settings;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(ResetUserPassword::class)]
class ResetUserPasswordTest extends FeatureTestCase
{
    #[Test]
    public function test_command_sends_a_password_reset_email_to_a_local_user()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->artisan('2fauth:reset-user-password', ['user' => $user->email])
            ->assertSuccessful();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    #[Test]
    public function test_command_sends_a_password_reset_email_to_an_sso_account_when_allowed()
    {
        Notification::fake();
        Settings::set('allowPasswordForSsoAccounts', true);

        $user = User::factory()->ssoUser()->create(['email' => 'real@example.org']);

        $this->artisan('2fauth:reset-user-password', ['user' => $user->id])
            ->assertSuccessful();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    #[Test]
    public function test_command_fails_for_an_sso_account_when_password_usage_is_forbidden()
    {
        Notification::fake();

        $user = User::factory()->ssoUser()->create(['email' => 'real@example.org']);

        $this->artisan('2fauth:reset-user-password', ['user' => $user->id])
            ->assertFailed();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_command_fails_when_email_is_a_placeholder()
    {
        Notification::fake();

        $user = User::factory()->ssoUser()->create(['oauth_id' => '12345', 'email' => '12345@github']);

        $this->artisan('2fauth:reset-user-password', ['user' => $user->id])
            ->assertFailed();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_command_fails_with_unknown_user()
    {
        $this->artisan('2fauth:reset-user-password', ['user' => 9999])
            ->assertFailed();
    }
}
