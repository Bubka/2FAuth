<?php

namespace Tests\Feature\Migrations;

use App\Facades\Settings;
use App\Models\TwoFAccount;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\OtpTestData;
use Tests\FeatureTestCase;

/**
 * ScrubInvalidUtf8TwoFAccountLabelsMigrationTest test class
 */
class ScrubInvalidUtf8TwoFAccountLabelsMigrationTest extends FeatureTestCase
{
    protected Migration $migration;

    protected function setUp() : void
    {
        parent::setUp();

        $this->migration = require database_path('migrations/2026_12_09_000000_scrub_invalid_utf8_twofaccount_labels.php');
    }

    #[Test]
    public function test_up_scrubs_malformed_labels_when_encryption_is_off()
    {
        Settings::set('useEncryption', false);
        $account = TwoFAccount::factory()->for(User::factory()->create())->create();
        DB::table('twofaccounts')->where('id', $account->id)->update([
            'account' => OtpTestData::ACCOUNT_WITH_INVALID_UTF8,
            'service' => OtpTestData::ACCOUNT_WITH_INVALID_UTF8,
        ]);

        $this->migration->up();

        $this->assertDatabaseHas('twofaccounts', [
            'id'      => $account->id,
            'account' => OtpTestData::ACCOUNT_SCRUBBED,
            'service' => OtpTestData::ACCOUNT_SCRUBBED,
        ]);
    }

    #[Test]
    public function test_up_scrubs_malformed_labels_when_encryption_is_on()
    {
        Settings::set('useEncryption', true);
        $account = TwoFAccount::factory()->for(User::factory()->create())->create();
        DB::table('twofaccounts')->where('id', $account->id)->update([
            'account' => Crypt::encryptString(OtpTestData::ACCOUNT_WITH_INVALID_UTF8),
        ]);

        $this->migration->up();

        $this->assertSame(
            OtpTestData::ACCOUNT_SCRUBBED,
            Crypt::decryptString(DB::table('twofaccounts')->where('id', $account->id)->value('account'))
        );
    }

    #[Test]
    public function test_up_leaves_valid_labels_untouched()
    {
        Settings::set('useEncryption', false);
        $account = TwoFAccount::factory()->for(User::factory()->create())->create(['account' => OtpTestData::ACCOUNT, 'service' => OtpTestData::SERVICE]);

        $this->migration->up();

        $this->assertDatabaseHas('twofaccounts', [
            'id'      => $account->id,
            'account' => OtpTestData::ACCOUNT,
            'service' => OtpTestData::SERVICE,
        ]);
    }
}
