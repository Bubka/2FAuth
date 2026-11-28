<?php

namespace Tests\Feature\Listeners;

use App\Events\Traits\HasSharingScopes;
use App\Facades\TwoFAccounts;
use App\Listeners\SendTwoFAccountOwnershipTransferredNotification;
use App\Listeners\SendTwoFAccountSharedNotification;
use App\Listeners\SendTwoFAccountShareRevokedNotification;
use App\Models\TwoFAccount;
use App\Models\User;
use App\Notifications\TwoFAccountOwnershipTransferredFromNotification;
use App\Notifications\TwoFAccountOwnershipTransferredToNotification;
use App\Notifications\TwoFAccountSharedNotification;
use App\Notifications\TwoFAccountShareRevokedNotification;
use App\Services\TwoFAccountShareService;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * SendNotificationTest test class
 */
#[CoversClass(SendTwoFAccountOwnershipTransferredNotification::class)]
#[CoversClass(SendTwoFAccountSharedNotification::class)]
#[CoversClass(SendTwoFAccountShareRevokedNotification::class)]
#[CoversClass(HasSharingScopes::class)]
class SendNotificationTest extends FeatureTestCase
{
    #[Test]
    public function test_transferOwnership_notifications_are_sent_to_users()
    {
        Notification::fake();

        $previousOwner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($previousOwner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $newOwner = User::factory()->create();
        $newOwner->save();

        TwoFAccounts::transferOwnership($twofaccount, $newOwner);

        Notification::assertSentTo($newOwner, TwoFAccountOwnershipTransferredToNotification::class);
        Notification::assertSentTo($previousOwner, TwoFAccountOwnershipTransferredFromNotification::class);
    }

    #[Test]
    public function test_transferOwnership_notification_fails_silently()
    {
        config(['mail.default' => 'smtp']);
        config(['mail.mailers.smtp.port' => 'invalidPortNumberToTriggerSmtpTransportError']);

        $previousOwner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($previousOwner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $newOwner = User::factory()->create();
        $newOwner->save();

        TwoFAccounts::transferOwnership($twofaccount, $newOwner);

        config(['mail.default' => 'array']);
    }

    #[Test]
    public function test_shared_notification_is_sent_to_user()
    {
        Notification::fake();

        $owner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $targetUser = User::factory()->create();
        $targetUser['preferences->notifyOnShare'] = true;
        $targetUser->save();

        $service = new TwoFAccountShareService();
        $service->shareWithUser($twofaccount, $owner, $targetUser);

        Notification::assertSentTo($targetUser, TwoFAccountSharedNotification::class);
    }

    #[Test]
    public function test_shared_notification_is_sent_to_user_over_its_preferences()
    {
        Notification::fake();

        $owner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $targetUser = User::factory()->create();
        $targetUser['preferences->notifyOnShare'] = false;
        $targetUser->save();

        $anotherTargetUser = User::factory()->create();
        $anotherTargetUser['preferences->notifyOnShare'] = false;
        $anotherTargetUser->save();

        $service = new TwoFAccountShareService();
        $service->shareWithUsers($twofaccount, $owner, collect([$targetUser, $anotherTargetUser]));

        Notification::assertSentTo($targetUser, TwoFAccountSharedNotification::class);
        Notification::assertSentTo($anotherTargetUser, TwoFAccountSharedNotification::class);
    }

    #[Test]
    public function test_shared_notification_fails_silently()
    {
        config(['mail.default' => 'smtp']);
        config(['mail.mailers.smtp.port' => 'invalidPortNumberToTriggerSmtpTransportError']);

        $owner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $targetUser = User::factory()->create();
        $targetUser['preferences->notifyOnShare'] = true;
        $targetUser->save();

        $service = new TwoFAccountShareService();
        $service->shareWithUsers($twofaccount, $owner, collect([$targetUser]));

        config(['mail.default' => 'array']);
    }

    #[Test]
    public function test_share_revoked_notification_is_sent_to_every_users_over_its_preferences()
    {
        Notification::fake();

        $owner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $targetUser = User::factory()->create();
        $targetUser['preferences->notifyOnShare'] = false;
        $targetUser->save();

        $anotherUser = User::factory()->create();
        $anotherUser['preferences->notifyOnShare'] = false;
        $anotherUser->save();

        $service = new TwoFAccountShareService();
        $service->shareWithUsers($twofaccount, $owner, collect([$targetUser, $anotherUser]));

        $service->revokeAllUserShares($twofaccount, true);

        Notification::assertSentTo($targetUser, TwoFAccountShareRevokedNotification::class);
        Notification::assertSentTo($anotherUser, TwoFAccountShareRevokedNotification::class);
    }

    #[Test]
    public function test_share_revoked_notification_fails_silently()
    {
        config(['mail.default' => 'smtp']);
        config(['mail.mailers.smtp.port' => 'invalidPortNumberToTriggerSmtpTransportError']);

        $owner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $targetUser = User::factory()->create();
        $targetUser['preferences->notifyOnShare'] = false;
        $targetUser->save();

        $service = new TwoFAccountShareService();
        $service->shareWithUser($twofaccount, $owner, $targetUser);

        $targetUser['preferences->notifyOnShare'] = true;
        $targetUser->save();

        $result = $service->revokeUserShare($twofaccount, $targetUser);

        config(['mail.default' => 'array']);
    }
}
