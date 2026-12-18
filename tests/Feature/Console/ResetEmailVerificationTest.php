<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ResetEmailVerification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\FeatureTestCase;

#[CoversClass(ResetEmailVerification::class)]
class ResetEmailVerificationTest extends FeatureTestCase
{
    private const CONFIRMATION = 'Reset the email verification of %d account(s)? Their users will lose access to their 2FA accounts until they verify their address, and their shares will be suspended';

    protected function setUp() : void
    {
        parent::setUp();

        // The command refuses to run without a real mail delivery
        config(['mail.default' => 'smtp']);
        $this->enforceEmailVerification();
    }

    private function isVerified(User $user) : bool
    {
        return $user->fresh()->email_verified_at !== null;
    }

    #[Test]
    public function test_command_resets_verified_local_accounts_only()
    {
        $local     = User::factory()->create();
        $other     = User::factory()->create();
        $sso       = User::factory()->ssoUser()->create();
        $admin     = User::factory()->administrator()->create();
        $unchanged = User::factory()->unverified()->create();

        $this->artisan('2fauth:reset-email-verification --force')
            ->expectsOutputToContain('2 account(s) reset')
            ->assertSuccessful();

        $this->assertFalse($this->isVerified($local));
        $this->assertFalse($this->isVerified($other));
        $this->assertTrue($this->isVerified($sso));
        $this->assertTrue($this->isVerified($admin));
        $this->assertFalse($this->isVerified($unchanged));
    }

    #[Test]
    public function test_command_resets_administrators_with_include_admins()
    {
        $admin = User::factory()->administrator()->create();
        $local = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification --force --include-admins')->assertSuccessful();

        $this->assertFalse($this->isVerified($admin));
        $this->assertFalse($this->isVerified($local));
    }

    #[Test]
    public function test_command_ignores_sso_accounts_even_with_include_admins()
    {
        $ssoAdmin = User::factory()->ssoUser()->administrator()->create();

        $this->artisan('2fauth:reset-email-verification --force --include-admins')
            ->expectsOutputToContain('No verified account to reset')
            ->assertSuccessful();

        $this->assertTrue($this->isVerified($ssoAdmin));
    }

    #[Test]
    public function test_dry_run_lists_the_accounts_without_changing_anything()
    {
        $local = User::factory()->create(['email' => 'local@example.org']);

        $this->artisan('2fauth:reset-email-verification --dry-run')
            ->expectsOutputToContain('local@example.org')
            ->expectsOutputToContain('1 account(s) would be reset')
            ->assertSuccessful();

        $this->assertTrue($this->isVerified($local));
    }

    #[Test]
    public function test_dry_run_does_not_need_a_real_mail_delivery()
    {
        config(['mail.default' => 'log']);
        User::factory()->create();

        $this->artisan('2fauth:reset-email-verification --dry-run')->assertSuccessful();
    }

    #[Test]
    public function test_command_asks_for_confirmation_and_resets_when_accepted()
    {
        $local = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification')
            ->expectsConfirmation(sprintf(self::CONFIRMATION, 1), 'yes')
            ->assertSuccessful();

        $this->assertFalse($this->isVerified($local));
    }

    #[Test]
    public function test_command_changes_nothing_when_confirmation_is_declined()
    {
        $local = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification')
            ->expectsConfirmation(sprintf(self::CONFIRMATION, 1), 'no')
            ->expectsOutputToContain('Nothing changed')
            ->assertSuccessful();

        $this->assertTrue($this->isVerified($local));
    }

    #[Test]
    public function test_command_can_target_a_single_account_by_id_or_email()
    {
        $first  = User::factory()->create();
        $second = User::factory()->create(['email' => 'second@example.org']);
        $third  = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification --force --user=' . $first->id)->assertSuccessful();
        $this->artisan('2fauth:reset-email-verification --force --user=SECOND@example.org')->assertSuccessful();

        $this->assertFalse($this->isVerified($first));
        $this->assertFalse($this->isVerified($second));
        $this->assertTrue($this->isVerified($third));
    }

    #[Test]
    public function test_user_option_does_not_reach_an_administrator_without_include_admins()
    {
        $admin = User::factory()->administrator()->create();

        $this->artisan('2fauth:reset-email-verification --force --user=' . $admin->id)
            ->expectsOutputToContain('No verified account to reset')
            ->assertSuccessful();

        $this->assertTrue($this->isVerified($admin));
    }

    #[Test]
    public function test_command_reports_when_there_is_nothing_to_reset()
    {
        User::factory()->unverified()->create();

        $this->artisan('2fauth:reset-email-verification --force')
            ->expectsOutputToContain('No verified account to reset')
            ->assertSuccessful();
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('provideUnsuitableMailers')]
    public function test_command_refuses_to_run_without_a_real_mail_delivery(string $mailer)
    {
        config(['mail.default' => $mailer]);
        $local = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification')
            ->expectsOutputToContain('no verification link could reach the users')
            ->assertFailed();

        $this->assertTrue($this->isVerified($local));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideUnsuitableMailers() : array
    {
        return [
            'LOG_MAILER'   => ['log'],
            'ARRAY_MAILER' => ['array'],
        ];
    }

    #[Test]
    public function test_force_overrides_the_mail_delivery_check()
    {
        config(['mail.default' => 'log']);
        $local = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification --force')->assertSuccessful();

        $this->assertFalse($this->isVerified($local));
    }

    #[Test]
    public function test_command_refuses_to_run_behind_an_auth_proxy()
    {
        $local = User::factory()->create();
        $this->app['auth']->shouldUse(EmailVerificationTestData::REVERSE_PROXY_GUARD);

        $this->artisan('2fauth:reset-email-verification --force')
            ->expectsOutputToContain('authentication proxy')
            ->assertFailed();

        $this->assertTrue($this->isVerified($local));
    }

    #[Test]
    public function test_command_warns_when_the_verification_is_not_enforced()
    {
        $this->enforceEmailVerification(false);
        $local = User::factory()->create();

        $this->artisan('2fauth:reset-email-verification --force')
            ->expectsOutputToContain('ENFORCE_EMAIL_VERIFICATION is not enabled')
            ->assertSuccessful();

        $this->assertFalse($this->isVerified($local));
    }

    #[Test]
    public function test_command_lifts_the_cooldown_so_the_user_gets_a_link_at_next_sign_in()
    {
        $local = User::factory()->create();
        // A link sent before the account got verified
        Cache::put('verification-link-sent:' . $local->id, true, now()->addHour());

        $this->artisan('2fauth:reset-email-verification --force')->assertSuccessful();

        $this->assertFalse(Cache::has('verification-link-sent:' . $local->id));
    }

    #[Test]
    public function test_command_leaves_pending_email_changes_untouched()
    {
        $local = User::factory()->create();
        $local->emailChangeRequest()->create(['email' => EmailVerificationTestData::NEW_EMAIL, 'token' => EmailVerificationTestData::TOKEN]);

        $this->artisan('2fauth:reset-email-verification --force')->assertSuccessful();

        $this->assertDatabaseHas('email_change_requests', ['user_id' => $local->id]);
    }
}
