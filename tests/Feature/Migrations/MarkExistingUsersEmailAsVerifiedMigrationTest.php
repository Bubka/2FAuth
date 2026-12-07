<?php

namespace Tests\Feature\Migrations;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * MarkExistingUsersEmailAsVerifiedMigrationTest test class
 */
class MarkExistingUsersEmailAsVerifiedMigrationTest extends FeatureTestCase
{
    protected Migration $migration;

    protected function setUp() : void
    {
        parent::setUp();

        $this->migration = require database_path('migrations/2026_12_05_166834_mark_existing_users_email_as_verified.php');
    }

    #[Test]
    public function test_up_marks_unverified_users_as_verified()
    {
        $unverified = User::factory()->unverified()->create();

        $this->migration->up();

        $this->assertNotNull($unverified->fresh()->email_verified_at);
    }

    #[Test]
    public function test_up_does_not_alter_existing_verification_dates()
    {
        $date     = now()->subYear()->startOfSecond();
        $verified = User::factory()->create(['email_verified_at' => $date]);

        $this->migration->up();

        $this->assertTrue($date->equalTo($verified->fresh()->email_verified_at));
    }

    #[Test]
    public function test_up_does_nothing_when_all_users_are_verified()
    {
        User::factory()->count(2)->create();

        $this->migration->up();

        $this->assertSame(0, User::whereNull('email_verified_at')->count());
    }
}
