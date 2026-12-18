<?php

namespace Tests\Feature\Models;

use App\Facades\IconStore;
use App\Facades\Settings;
use App\Models\AuthLog;
use App\Models\Group;
use App\Models\TwoFAccount;
use App\Models\TwoFAccountShare;
use App\Listeners\DeleteEmailChangeRequest;
use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChangeRequested;
use App\Notifications\VerifyEmail;
use App\Observers\UserObserver;
use Database\Factories\AuthLogFactory;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\EmailVerificationTestData;
use Tests\Data\OtpTestData;
use Tests\FeatureTestCase;

/**
 * UserModelTest test class
 */
#[CoversClass(User::class)]
#[CoversClass(UserObserver::class)]
#[CoversClass(DeleteEmailChangeRequest::class)]
class UserModelTest extends FeatureTestCase
{
    #[Test]
    public function test_admin_scope_returns_only_admin()
    {
        User::factory()->count(4)->create();

        $firstAdmin = User::factory()->administrator()->create([
            'name' => 'first',
        ]);
        $secondAdmin = User::factory()->administrator()->create([
            'name' => 'secondAdmin',
        ]);

        $admins = User::admins()->get();

        $this->assertCount(2, $admins);
        $this->assertEquals($admins[0]->is_admin, true);
        $this->assertEquals($admins[1]->is_admin, true);
        $this->assertEquals($admins[0]->name, $firstAdmin->name);
        $this->assertEquals($admins[1]->name, $secondAdmin->name);
    }

    #[Test]
    public function test_isAdministrator_returns_correct_state()
    {
        $user  = User::factory()->create();
        $admin = User::factory()->administrator()->create();

        $this->assertEquals($user->isAdministrator(), false);
        $this->assertEquals($admin->isAdministrator(), true);
    }

    #[Test]
    public function test_promoteToAdministrator_sets_administrator_status()
    {
        $user = User::factory()->create();

        $user->promoteToAdministrator();

        $this->assertEquals($user->isAdministrator(), true);
    }

    #[Test]
    public function test_promoteToAdministrator_demote_administrator_status()
    {
        $admin = User::factory()->administrator()->create();
        // We need another admin to prevent demoting event returning false
        // and blocking the demotion
        $another_admin = User::factory()->administrator()->create();

        $admin->promoteToAdministrator(false);
        $admin->save();

        $this->assertFalse($admin->isAdministrator());
    }

    #[Test]
    public function test_resetPassword_resets_password_with_success()
    {
        $user        = User::factory()->create();
        $oldPassword = $user->password;

        $user->resetPassword();

        $this->assertNotEquals($user->password, $oldPassword);
    }

    #[Test]
    public function test_resetPassword_dispatch_event()
    {
        Event::fake();
        $user = User::factory()->create();

        Event::assertDispatched(
            PasswordReset::class,
            $user->resetPassword()
        );
    }

    #[Test]
    public function test_delete_removes_user_data()
    {
        Artisan::call('passport:install', [
            '--verbose'        => 2,
            '--no-interaction' => 1,
        ]);

        Artisan::call('passport:client', [
            '--personal' => true,
            '--name'     => config('app.name'),
            '--provider' => config('guards.api-guard.provider', 'users'),
        ]);

        $user = User::factory()->create();
        TwoFAccount::factory()->for($user)->create();
        AuthLog::factory()->for($user, 'authenticatable')->create();
        Group::factory()->for($user)->create();

        DB::table('webauthn_credentials')->insert([
            'id'                   => '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg',
            'authenticatable_type' => \App\Models\User::class,
            'authenticatable_id'   => $user->id,
            'user_id'              => 'e8af6f703f8042aa91c30cf72289aa07',
            'counter'              => 0,
            'rp_id'                => 'http://localhost',
            'origin'               => 'http://localhost',
            'aaguid'               => '00000000-0000-0000-0000-000000000000',
            'attestation_format'   => 'none',
            'public_key'           => 'eyJpdiI6Imp0U0NVeFNNbW45KzEvMXpad2p2SUE9PSIsInZhbHVlIjoic0VxZ2I1WnlHM2lJakhkWHVkK2kzMWtibk1IN2ZlaExGT01qOElXMDdRTjhnVlR0TDgwOHk1S0xQUy9BQ1JCWHRLNzRtenNsMml1dVQydWtERjFEU0h0bkJGT2RwUXE1M1JCcVpablE2Y2VGV2YvVEE2RGFIRUE5L0x1K0JIQXhLVE1aNVNmN3AxeHdjRUo2V0hwREZSRTJYaThNNnB1VnozMlVXZEVPajhBL3d3ODlkTVN3bW54RTEwSG0ybzRQZFFNNEFrVytUYThub2IvMFRtUlBZamoyZElWKzR1bStZQ1IwU3FXbkYvSm1FU2FlMTFXYUo0SG9kc1BDME9CNUNKeE9IelE5d2dmNFNJRXBKNUdlVzJ3VHUrQWJZRFluK0hib0xvVTdWQ0ZISjZmOWF3by83aVJES1dxbU9Zd1lhRTlLVmhZSUdlWmlBOUFtcTM2ZVBaRWNKNEFSQUhENk5EaC9hN3REdnVFbm16WkRxekRWOXd4cVcvZFdKa2tlWWJqZWlmZnZLS0F1VEVCZEZQcXJkTExiNWRyQmxsZWtaSDRlT3VVS0ZBSXFBRG1JMjRUMnBKRXZxOUFUa2xxMjg2TEplUzdscVo2UytoVU5SdXk1OE1lcFN6aU05ZkVXTkdIM2tKM3Q5bmx1TGtYb1F5bGxxQVR3K3BVUVlia1VybDFKRm9lZDViNzYraGJRdmtUb2FNTEVGZmZYZ3lYRDRiOUVjRnJpcTVvWVExOHJHSTJpMnVBZ3E0TmljbUlKUUtXY2lSWDh1dE5MVDNRUzVRSkQrTjVJUU8rSGhpeFhRRjJvSEdQYjBoVT0iLCJtYWMiOiI5MTdmNWRkZGE5OTEwNzQ3MjhkYWVhYjRlNjk0MWZlMmI5OTQ4YzlmZWI1M2I4OGVkMjE1MjMxNjUwOWRmZTU2IiwidGFnIjoiIn0=',
            'updated_at'           => now(),
            'created_at'           => now(),
        ]);

        $user->createToken('myToken', []);
        Password::broker('webauthn')->createToken($user);
        Password::broker()->createToken($user);

        $user->delete();

        $this->assertDatabaseMissing('twofaccounts', [
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('groups', [
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('webauthn_credentials', [
            'authenticatable_id' => $user->id,
        ]);
        $this->assertDatabaseMissing(config('auth.passwords.webauthn.table'), [
            'email' => $user->email,
        ]);
        $this->assertDatabaseMissing('oauth_access_tokens', [
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing(config('auth.passwords.users.table'), [
            'email' => $user->email,
        ]);
        $this->assertDatabaseMissing('auth_logs', [
            'authenticatable_id' => $user->id,
        ]);
    }

    #[Test]
    public function test_delete_flushes_icons_of_user_twofaccounts()
    {
        Storage::fake('icons');

        $user = User::factory()->create();

        $twofaccount = TwoFAccount::factory()->for($user)->create([
            'icon' => OtpTestData::ICON_PNG,
        ]);
        IconStore::store(OtpTestData::ICON_PNG, base64_decode(OtpTestData::ICON_PNG_DATA));

        Storage::disk('icons')->assertExists($twofaccount->icon);

        $user->delete();

        Storage::disk('icons')->assertMissing($twofaccount->icon);
    }

    #[Test]
    public function test_delete_removes_shares_for_owned_twofaccounts()
    {
        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        $share = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);

        $owner->delete();

        $this->assertDatabaseMissing('twofaccount_shares', [
            'id' => $share->id,
        ]);
    }

    #[Test]
    public function test_delete_removes_shares_where_deleted_user_is_target()
    {
        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        $share = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);

        $targetUser->delete();

        $this->assertDatabaseMissing('twofaccount_shares', [
            'id' => $share->id,
        ]);
        $this->assertDatabaseHas('twofaccounts', [
            'id' => $twofaccount->id,
        ]);
    }

    #[Test]
    public function test_delete_removes_shares_where_deleted_user_is_creator()
    {
        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        $share = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);

        $owner->delete();

        $this->assertDatabaseMissing('twofaccount_shares', [
            'id' => $share->id,
        ]);
    }

    #[Test]
    public function test_sharedTwofaccounts_returns_all_shared_accounts()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        $owner = User::factory()->create();
        $targetUser = User::factory()->create();

        $twofaccountA = TwoFAccount::factory()->for($owner)->create();
        $twofaccountB = TwoFAccount::factory()->for($owner)->create();

        $userScopeShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccountA->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);
        $allUsersScopeShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccountB->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $owner->id,
        ]);

        $shares = $owner->sharedTwofaccounts()->get();

        $this->assertCount(2, $shares);
        $this->assertTrue($shares->contains('id', $userScopeShare->id));
        $this->assertTrue($shares->contains('id', $allUsersScopeShare->id));
    }

    #[Test]
    public function test_sharedTwofaccounts_excludes_all_users_scope_when_disabled()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', false);

        $owner = User::factory()->create();
        $targetUser = User::factory()->create();

        $twofaccountA = TwoFAccount::factory()->for($owner)->create();
        $twofaccountB = TwoFAccount::factory()->for($owner)->create();

        $userScopeShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccountA->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);
        $allUsersScopeShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccountB->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $owner->id,
        ]);

        $shares = $owner->sharedTwofaccounts()->get();

        $this->assertCount(1, $shares);
        $this->assertTrue($shares->contains('id', $userScopeShare->id));
        $this->assertFalse($shares->contains('id', $allUsersScopeShare->id));
    }

    #[Test]
    public function test_sharedTwofaccounts_returns_empty_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);
        Settings::set('enableAllUsersSharingScope', true);

        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);

        $shares = $owner->sharedTwofaccounts()->get();

        $this->assertCount(0, $shares);
    }

    #[Test]
    public function test_borrowedTwofaccounts_returns_only_borrowed_accounts()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $anotherUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        $targetShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);
        TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);

        $borrowedTwofaccounts = $targetUser->borrowedTwofaccounts()->get();

        $this->assertCount(1, $borrowedTwofaccounts);
        $this->assertTrue($borrowedTwofaccounts->contains('id', $targetShare->id));
    }

    #[Test]
    public function test_borrowedTwofaccounts_excludes_all_users_scope_when_disabled()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', false);

        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $twofaccountA = TwoFAccount::factory()->for($owner)->create();
        $twofaccountB = TwoFAccount::factory()->for($owner)->create();

        $userScopeShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccountA->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);
        $allUsersScopeShare = TwoFAccountShare::create([
            'twofaccount_id' => $twofaccountB->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $owner->id,
        ]);

        $borrowedShares = $targetUser->borrowedTwofaccounts()->get();

        $this->assertCount(1, $borrowedShares);
        $this->assertTrue($borrowedShares->contains('id', $userScopeShare->id));
        $this->assertFalse($borrowedShares->contains('id', $allUsersScopeShare->id));
    }

    #[Test]
    public function test_borrowedTwofaccounts_returns_empty_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);
        Settings::set('enableAllUsersSharingScope', true);

        $owner = User::factory()->create();
        $targetUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        TwoFAccountShare::create([
            'twofaccount_id' => $twofaccount->id,
            'shared_with_user_id' => $targetUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $owner->id,
        ]);

        $borrowedShares = $targetUser->borrowedTwofaccounts()->get();

        $this->assertCount(0, $borrowedShares);
    }

    #[Test]
    public function test_delete_does_not_delete_the_only_admin()
    {
        $admin = User::factory()->administrator()->create();
        $this->assertEquals(1, User::admins()->count());

        $isDeleted = $admin->delete();

        $this->assertFalse($isDeleted);
    }

    #[Test]
    public function test_getFromCredentialId_retreives_the_user()
    {
        $user = User::factory()->create();

        DB::table('webauthn_credentials')->insert([
            'id'                   => '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg',
            'authenticatable_type' => \App\Models\User::class,
            'authenticatable_id'   => $user->id,
            'user_id'              => 'e8af6f703f8042aa91c30cf72289aa07',
            'counter'              => 0,
            'rp_id'                => 'http://localhost',
            'origin'               => 'http://localhost',
            'aaguid'               => '00000000-0000-0000-0000-000000000000',
            'attestation_format'   => 'none',
            'public_key'           => 'eyJpdiI6Imp0U0NVeFNNbW45KzEvMXpad2p2SUE9PSIsInZhbHVlIjoic0VxZ2I1WnlHM2lJakhkWHVkK2kzMWtibk1IN2ZlaExGT01qOElXMDdRTjhnVlR0TDgwOHk1S0xQUy9BQ1JCWHRLNzRtenNsMml1dVQydWtERjFEU0h0bkJGT2RwUXE1M1JCcVpablE2Y2VGV2YvVEE2RGFIRUE5L0x1K0JIQXhLVE1aNVNmN3AxeHdjRUo2V0hwREZSRTJYaThNNnB1VnozMlVXZEVPajhBL3d3ODlkTVN3bW54RTEwSG0ybzRQZFFNNEFrVytUYThub2IvMFRtUlBZamoyZElWKzR1bStZQ1IwU3FXbkYvSm1FU2FlMTFXYUo0SG9kc1BDME9CNUNKeE9IelE5d2dmNFNJRXBKNUdlVzJ3VHUrQWJZRFluK0hib0xvVTdWQ0ZISjZmOWF3by83aVJES1dxbU9Zd1lhRTlLVmhZSUdlWmlBOUFtcTM2ZVBaRWNKNEFSQUhENk5EaC9hN3REdnVFbm16WkRxekRWOXd4cVcvZFdKa2tlWWJqZWlmZnZLS0F1VEVCZEZQcXJkTExiNWRyQmxsZWtaSDRlT3VVS0ZBSXFBRG1JMjRUMnBKRXZxOUFUa2xxMjg2TEplUzdscVo2UytoVU5SdXk1OE1lcFN6aU05ZkVXTkdIM2tKM3Q5bmx1TGtYb1F5bGxxQVR3K3BVUVlia1VybDFKRm9lZDViNzYraGJRdmtUb2FNTEVGZmZYZ3lYRDRiOUVjRnJpcTVvWVExOHJHSTJpMnVBZ3E0TmljbUlKUUtXY2lSWDh1dE5MVDNRUzVRSkQrTjVJUU8rSGhpeFhRRjJvSEdQYjBoVT0iLCJtYWMiOiI5MTdmNWRkZGE5OTEwNzQ3MjhkYWVhYjRlNjk0MWZlMmI5OTQ4YzlmZWI1M2I4OGVkMjE1MjMxNjUwOWRmZTU2IiwidGFnIjoiIn0=',
            'updated_at'           => now(),
            'created_at'           => now(),
        ]);

        $searched = User::getFromCredentialId('-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg');

        $this->assertEquals($user->id, $searched->id);
    }

    #[Test]
    public function test_authentications_returns_user_auth_logs_sorted_by_latest_id()
    {
        $user = User::factory()->create();

        $tenDaysAgoAuthLog  = AuthLog::factory()->daysAgo(10)->for($user, 'authenticatable')->create();
        $fiveDaysAgoAuthLog = AuthLog::factory()->daysAgo(5)->for($user, 'authenticatable')->create();
        $lastAuthLog        = AuthLog::factory()->daysAgo(1)->for($user, 'authenticatable')->create();

        $authentications = $user->authentications()->get();

        $this->assertCount(3, $authentications);
        $this->assertEquals($lastAuthLog->id, $authentications[0]->id);
        $this->assertEquals($fiveDaysAgoAuthLog->id, $authentications[1]->id);
        $this->assertEquals($tenDaysAgoAuthLog->id, $authentications[2]->id);
    }

    #[Test]
    public function test_authentications_returns_user_auth_logs_only()
    {
        $user        = User::factory()->create();
        $anotherUser = User::factory()->create();

        $userAuthLog = AuthLog::factory()->daysAgo(10)->for($user, 'authenticatable')->create();
        AuthLog::factory()->daysAgo(5)->for($anotherUser, 'authenticatable')->create();

        $authentications = $user->authentications()->get();

        $this->assertCount(1, $authentications);
        $this->assertEquals($userAuthLog->id, $authentications[0]->id);
    }

    #[Test]
    public function test_authenticationsByPeriod_returns_last_month_auth_logs()
    {
        $user = User::factory()->create();

        $twoMonthsAgoAuthLog    = AuthLog::factory()->duringLastThreeMonth()->for($user, 'authenticatable')->create();
        $duringLastMonthAuthLog = AuthLog::factory()->duringLastMonth()->for($user, 'authenticatable')->create();

        $authentications = $user->authenticationsByPeriod(1);

        $this->assertCount(1, $authentications);
        $this->assertEquals($duringLastMonthAuthLog->id, $authentications[0]->id);
    }

    #[Test]
    public function test_authenticationsByPeriod_returns_last_three_months_auth_logs()
    {
        $user = User::factory()->create();

        $sixMonthsAgoAuthLog    = AuthLog::factory()->duringLastSixMonth()->for($user, 'authenticatable')->create();
        $threeMonthsAgoAuthLog  = AuthLog::factory()->duringLastThreeMonth()->for($user, 'authenticatable')->create();
        $duringLastMonthAuthLog = AuthLog::factory()->duringLastMonth()->for($user, 'authenticatable')->create();

        $authentications = $user->authenticationsByPeriod(3);

        $this->assertCount(2, $authentications);
        $this->assertEquals($duringLastMonthAuthLog->id, $authentications[0]->id);
        $this->assertEquals($threeMonthsAgoAuthLog->id, $authentications[1]->id);
    }

    #[Test]
    public function test_latestAuthentication_returns_user_latest_auth_logs()
    {
        $user = User::factory()->create();

        $twoMonthsAgoAuthLog    = AuthLog::factory()->duringLastThreeMonth()->for($user, 'authenticatable')->create();
        $duringLastMonthAuthLog = AuthLog::factory()->duringLastMonth()->for($user, 'authenticatable')->create();

        $authentications = $user->latestAuthentication()->get();

        $this->assertCount(1, $authentications);
        $this->assertEquals($duringLastMonthAuthLog->id, $authentications[0]->id);
    }

    #[Test]
    public function test_latestAuthentication_returns_user_latest_auth_logs_only()
    {
        $user        = User::factory()->create();
        $anotherUser = User::factory()->create();

        $userAuthLog        = AuthLog::factory()->duringLastThreeMonth()->for($user, 'authenticatable')->create();
        $anotherUserAuthLog = AuthLog::factory()->duringLastMonth()->for($anotherUser, 'authenticatable')->create();

        $authentications = $user->latestAuthentication()->get();

        $this->assertCount(1, $authentications);
        $this->assertEquals($userAuthLog->id, $authentications[0]->id);
    }

    #[Test]
    public function test_lastLoginAt_returns_user_last_auth_date()
    {
        $user = User::factory()->create();
        $now  = now();

        $tenDaysAgoAuthLog  = AuthLog::factory()->daysAgo(10)->for($user, 'authenticatable')->create();
        $fiveDaysAgoAuthLog = AuthLog::factory()->daysAgo(5)->for($user, 'authenticatable')->create();
        $lastAuthLog        = AuthLog::factory()->at($now)->for($user, 'authenticatable')->create();

        $lastLoginAt = $user->lastLoginAt();

        $this->assertEquals($lastLoginAt->startOfSecond(), $now->startOfSecond());
    }

    #[Test]
    public function test_lastLoginAt_returns_null_if_user_has_no_login()
    {
        $user = User::factory()->create();
        AuthLog::factory()->logoutOnly()->for($user, 'authenticatable')->create();

        $lastLoginAt = $user->lastLoginAt();

        $this->assertNull($lastLoginAt);
    }

    #[Test]
    public function test_lastSuccessfulLoginAt_returns_user_last_successful_login_date()
    {
        $user = User::factory()->create();
        $now  = now();
        AuthLog::factory()->at($now)->for($user, 'authenticatable')->create();

        $lastSuccessfulLoginAt = $user->lastSuccessfulLoginAt();

        $this->assertEquals($lastSuccessfulLoginAt->startOfSecond(), $now->startOfSecond());
    }

    #[Test]
    public function test_lastSuccessfulLoginAt_returns_null_if_user_has_no_successful_login()
    {
        $user = User::factory()->create();
        $now  = now();
        AuthLog::factory()->at($now)->failedLogin()->for($user, 'authenticatable')->create();

        $lastSuccessfulLoginAt = $user->lastSuccessfulLoginAt();

        $this->assertNull($lastSuccessfulLoginAt);
    }

    #[Test]
    public function test_lastLoginIp_returns_user_last_login_ip()
    {
        $user = User::factory()->create();
        AuthLog::factory()->for($user, 'authenticatable')->create();

        $lastLoginIp = $user->lastLoginIp();

        $this->assertEquals(AuthLogFactory::IP, $lastLoginIp);
    }

    #[Test]
    public function test_lastLoginIp_returns_null_if_user_has_no_auth_log()
    {
        $user = User::factory()->create();

        $lastLoginIp = $user->lastLoginIp();

        $this->assertNull($lastLoginIp);
    }

    #[Test]
    public function test_lastSuccessfulLoginIp_returns_user_last_successful_login_ip()
    {
        $user = User::factory()->create();
        AuthLog::factory()->for($user, 'authenticatable')->create();

        $lastSuccessfulLoginIp = $user->lastSuccessfulLoginIp();

        $this->assertEquals(AuthLogFactory::IP, $lastSuccessfulLoginIp);
    }

    #[Test]
    public function test_lastSuccessfulLoginIp_returns_null_if_user_has_no_successful_login()
    {
        $user = User::factory()->create();
        AuthLog::factory()->failedLogin()->for($user, 'authenticatable')->create();

        $lastSuccessfulLoginIp = $user->lastSuccessfulLoginIp();

        $this->assertNull($lastSuccessfulLoginIp);
    }

    #[Test]
    public function test_previousLoginAt_returns_user_last_auth_date()
    {
        $user      = User::factory()->create();
        $now       = now();
        $yesterday = now()->subDay();

        $yesterdayAuthLog = AuthLog::factory()->at($yesterday)->for($user, 'authenticatable')->create();
        $lastAuthLog      = AuthLog::factory()->at($now)->for($user, 'authenticatable')->create();

        $previousLoginAt = $user->previousLoginAt();

        $this->assertEquals($previousLoginAt->startOfSecond(), $yesterday->startOfSecond());
    }

    #[Test]
    public function test_previousLoginAt_returns_null_if_user_has_no_auth_log()
    {
        $user = User::factory()->create();

        $previousLoginAt = $user->previousLoginAt();

        $this->assertNull($previousLoginAt);
    }

    #[Test]
    public function test_previousLoginIp_returns_user_last_auth_ip()
    {
        $user      = User::factory()->create();
        $yesterday = now()->subDay();

        AuthLog::factory()->for($user, 'authenticatable')->create();
        AuthLog::factory()->at($yesterday)->for($user, 'authenticatable')->create();

        $previousLoginIp = $user->previousLoginIp();

        $this->assertEquals(AuthLogFactory::IP, $previousLoginIp);
    }

    #[Test]
    public function test_previousLoginIp_returns_null_if_user_has_no_auth_log()
    {
        $user = User::factory()->create();

        $previousLoginIp = $user->previousLoginIp();

        $this->assertNull($previousLoginIp);
    }

    #[Test]
    public function test_requiresEmailVerification_returns_false_when_verification_is_not_enforced()
    {
        $user = User::factory()->unverified()->create();

        $this->assertFalse($user->requiresEmailVerification());
        $this->assertTrue($user->isEmailVerificationSatisfied());
    }

    #[Test]
    public function test_isEmailVerificationEnforced_is_driven_by_the_env_config_only()
    {
        $this->assertFalse(User::isEmailVerificationEnforced());

        $this->enforceEmailVerification();
        $this->assertTrue(User::isEmailVerificationEnforced());

        // A stored app setting of the same name has no effect
        $this->enforceEmailVerification(false);
        Settings::set('enforceEmailVerification', true);
        $this->assertFalse(User::isEmailVerificationEnforced());
    }

    #[Test]
    public function test_requiresEmailVerification_returns_true_for_a_local_user_when_verification_is_enforced()
    {
        $this->enforceEmailVerification();

        $this->assertTrue(User::factory()->create()->requiresEmailVerification());
    }

    #[Test]
    public function test_requiresEmailVerification_returns_false_for_an_sso_user()
    {
        $this->enforceEmailVerification();

        $this->assertFalse(User::factory()->ssoUser()->unverified()->create()->requiresEmailVerification());
    }

    #[Test]
    public function test_requiresEmailVerification_returns_false_with_the_reverse_proxy_guard()
    {
        $this->enforceEmailVerification();
        $this->app['auth']->shouldUse(EmailVerificationTestData::REVERSE_PROXY_GUARD);

        $this->assertFalse(User::factory()->unverified()->create()->requiresEmailVerification());
        $this->assertFalse(User::isEmailVerificationEnforced());
    }

    #[Test]
    public function test_isEmailVerificationSatisfied_depends_on_the_verification_when_enforced()
    {
        $this->enforceEmailVerification();

        $this->assertTrue(User::factory()->create()->isEmailVerificationSatisfied());
        $this->assertFalse(User::factory()->unverified()->create()->isEmailVerificationSatisfied());
        $this->assertTrue(User::factory()->ssoUser()->unverified()->create()->isEmailVerificationSatisfied());
    }

    #[Test]
    public function test_withSatisfiedEmailVerification_scope_is_consistent_with_isEmailVerificationSatisfied()
    {
        $this->enforceEmailVerification();

        $verified   = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $sso        = User::factory()->ssoUser()->unverified()->create();

        $ids = User::withSatisfiedEmailVerification()->pluck('id')->all();

        $this->assertContains($verified->id, $ids);
        $this->assertContains($sso->id, $ids);
        $this->assertNotContains($unverified->id, $ids);
        $this->assertSame(
            User::all()->filter->isEmailVerificationSatisfied()->pluck('id')->sort()->values()->all(),
            collect($ids)->sort()->values()->all()
        );
    }

    #[Test]
    public function test_withSatisfiedEmailVerification_scope_returns_everyone_when_verification_is_not_enforced()
    {
        User::factory()->create();
        User::factory()->unverified()->create();

        $this->assertCount(2, User::withSatisfiedEmailVerification()->get());
    }

    #[Test]
    public function test_sendEmailVerificationNotification_sends_the_notification_to_a_user_who_requires_it()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    #[Test]
    public function test_sendEmailVerificationNotification_sends_nothing_when_verification_is_not_enforced()
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_sendEmailVerificationNotificationUnlessRecent_sends_once_per_cooldown()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();

        $this->assertTrue($user->sendEmailVerificationNotificationUnlessRecent());
        $this->assertFalse($user->sendEmailVerificationNotificationUnlessRecent());

        $this->travel(User::VERIFICATION_LINK_COOLDOWN_MINUTES + 1)->minutes();
        $this->assertTrue($user->sendEmailVerificationNotificationUnlessRecent());

        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
    }

    #[Test]
    public function test_sendEmailVerificationNotification_starts_the_cooldown()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        $this->assertFalse($user->sendEmailVerificationNotificationUnlessRecent());
    }

    #[Test]
    public function test_explicit_sendings_are_not_held_back_by_the_cooldown()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();
        $user->sendEmailVerificationNotification();

        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
    }

    #[Test]
    public function test_sendEmailVerificationNotificationUnlessRecent_ignores_verified_and_unconcerned_users()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->assertFalse(User::factory()->create()->sendEmailVerificationNotificationUnlessRecent());
        $this->assertFalse(User::factory()->ssoUser()->unverified()->create()->sendEmailVerificationNotificationUnlessRecent());

        $this->enforceEmailVerification(false);
        $this->assertFalse(User::factory()->unverified()->create()->sendEmailVerificationNotificationUnlessRecent());

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_a_failed_sending_does_not_start_the_cooldown()
    {
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('mail down'));

        try {
            $user->sendEmailVerificationNotificationUnlessRecent();
            $this->fail('The failure must be rethrown');
        } catch (\RuntimeException) {
        }

        Notification::swap(new \Illuminate\Support\Testing\Fakes\NotificationFake);
        $this->assertTrue($user->sendEmailVerificationNotificationUnlessRecent());
    }

    #[Test]
    public function test_resetVerificationLinkCooldown_allows_a_new_automatic_sending()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotificationUnlessRecent();

        $user->resetVerificationLinkCooldown();

        $this->assertTrue($user->sendEmailVerificationNotificationUnlessRecent());
    }

    #[Test]
    public function test_routeNotificationForMail_targets_the_new_address_for_an_email_change_confirmation()
    {
        $user = User::factory()->create();

        $this->assertSame(
            EmailVerificationTestData::NEW_EMAIL,
            $user->routeNotificationFor('mail', new ConfirmEmailChange(EmailVerificationTestData::NEW_EMAIL, EmailVerificationTestData::TOKEN))
        );
        $this->assertSame(
            $user->email,
            $user->routeNotificationFor('mail', new EmailChangeRequested(EmailVerificationTestData::NEW_EMAIL))
        );
        $this->assertSame($user->email, $user->routeNotificationFor('mail'));
    }

    #[Test]
    public function test_deleting_a_user_deletes_its_pending_email_change_request()
    {
        $user = User::factory()->create();
        $user->emailChangeRequest()->create(['email' => EmailVerificationTestData::NEW_EMAIL, 'token' => EmailVerificationTestData::TOKEN]);

        $user->delete();

        $this->assertSame(0, EmailChangeRequest::count());
    }

    #[Test]
    public function test_a_password_reset_deletes_the_pending_email_change_request()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $user->emailChangeRequest()->create(['email' => EmailVerificationTestData::NEW_EMAIL, 'token' => EmailVerificationTestData::TOKEN]);
        $other->emailChangeRequest()->create(['email' => EmailVerificationTestData::OTHER_EMAIL, 'token' => EmailVerificationTestData::TOKEN]);

        event(new PasswordReset($user));

        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $user->id]);
        $this->assertDatabaseHas('email_change_requests', ['user_id' => $other->id]);
    }
}
