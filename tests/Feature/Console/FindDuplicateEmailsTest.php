<?php

namespace Tests\Feature\Console;

use App\Console\Commands\FindDuplicateEmails;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(FindDuplicateEmails::class)]
class FindDuplicateEmailsTest extends FeatureTestCase
{
    #[Test]
    public function test_command_succeeds_when_no_emails_collide()
    {
        User::factory()->count(2)->create();

        $this->artisan('2fauth:find-duplicate-emails')
            ->expectsOutputToContain('No accounts with case-colliding emails found')
            ->assertSuccessful();
    }

    #[Test]
    public function test_command_lists_accounts_whose_emails_only_differ_by_case()
    {
        $admin    = User::factory()->administrator()->create();
        $attacker = User::factory()->create();
        User::factory()->create();

        DB::table('users')->where('id', $admin->id)->update(['email' => 'LegacyAdmin@Example.org']);
        DB::table('users')->where('id', $attacker->id)->update(['email' => 'legacyadmin@example.org']);

        $this->artisan('2fauth:find-duplicate-emails')
            ->expectsOutputToContain('1 email(s) shared by several accounts')
            ->expectsOutputToContain('LegacyAdmin@Example.org')
            ->expectsOutputToContain('legacyadmin@example.org')
            ->assertFailed();
    }
}
