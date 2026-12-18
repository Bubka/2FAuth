<?php

namespace App\Providers;

use App\Events\GroupDeleted;
use App\Events\OtpGenerated;
use App\Events\ScanForNewReleaseCalled;
use App\Events\StoreIconsInDatabaseSettingChanged;
use App\Events\TwoFAccountDeleted;
use App\Events\TwoFAccountOwnershipTransferred;
use App\Events\TwoFAccountShared;
use App\Events\TwoFAccountShareRevoked;
use App\Events\VisitedByProxyUser;
use App\Listeners\Authentication\CancelWebauthnRecovery;
use App\Listeners\Authentication\FailedLoginListener;
use App\Listeners\Authentication\LoginListener;
use App\Listeners\Authentication\SendEmailVerificationLinkOnLogin;
use App\Listeners\Authentication\LogoutListener;
use App\Listeners\Authentication\OtherDeviceLogoutListener;
use App\Listeners\Authentication\RevokeBrowserApiToken;
use App\Listeners\Authentication\VisitedByProxyUserListener;
use App\Listeners\CleanIconStorage;
use App\Listeners\DeleteEmailChangeRequest;
use App\Listeners\DeleteRevokedTwoFAccountUserFavorites;
use App\Listeners\RevokePersonalAccessTokens;
use App\Listeners\DeleteRevokedTwoFAccountUserOrders;
use App\Listeners\DeleteTwoFAccountOtpLogs;
use App\Listeners\DeleteTwoFAccountUserOrders;
use App\Listeners\DissociateTwofaccountFromGroup;
use App\Listeners\LogNotificationListener;
use App\Listeners\LogOtpGeneration;
use App\Listeners\PruneTwoFAccountUserOrdersAfterOwnershipTransfer;
use App\Listeners\RegisterOpenId;
use App\Listeners\ReleaseRadar;
use App\Listeners\ResetUsersPreference;
use App\Listeners\SendTwoFAccountOwnershipTransferredNotification;
use App\Listeners\SendTwoFAccountSharedNotification;
use App\Listeners\SendTwoFAccountShareRevokedNotification;
use App\Listeners\ToggleIconReplicationToDatabase;
use App\Models\User;
use App\Observers\UserObserver;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use SocialiteProviders\Manager\SocialiteWasCalled;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        PasswordReset::class => [
            DeleteEmailChangeRequest::class,
            RevokePersonalAccessTokens::class,
        ],
        OtpGenerated::class => [
            LogOtpGeneration::class,
        ],
        TwoFAccountDeleted::class => [
            CleanIconStorage::class,
            DeleteTwoFAccountUserOrders::class,
            DeleteTwoFAccountOtpLogs::class,
        ],
        TwoFAccountOwnershipTransferred::class => [
            PruneTwoFAccountUserOrdersAfterOwnershipTransfer::class,
            SendTwoFAccountOwnershipTransferredNotification::class,
        ],
        TwoFAccountShared::class => [
            SendTwoFAccountSharedNotification::class,
        ],
        TwoFAccountShareRevoked::class => [
            DeleteRevokedTwoFAccountUserOrders::class,
            DeleteRevokedTwoFAccountUserFavorites::class,
            SendTwoFAccountShareRevokedNotification::class,
        ],
        GroupDeleted::class => [
            DissociateTwofaccountFromGroup::class,
            ResetUsersPreference::class,
        ],
        ScanForNewReleaseCalled::class => [
            ReleaseRadar::class,
        ],
        SocialiteWasCalled::class => [
            RegisterOpenId::class,
        ],
        NotificationSent::class => [
            LogNotificationListener::class,
        ],
        NotificationFailed::class => [
            LogNotificationListener::class,
        ],
        Login::class => [
            LoginListener::class,
            CancelWebauthnRecovery::class,
            SendEmailVerificationLinkOnLogin::class,
        ],
        Failed::class => [
            FailedLoginListener::class,
        ],
        Logout::class => [
            LogoutListener::class,
            RevokeBrowserApiToken::class,
        ],
        CurrentDeviceLogout::class => [
            RevokeBrowserApiToken::class,
        ],
        OtherDeviceLogout::class => [
            OtherDeviceLogoutListener::class,
        ],
        VisitedByProxyUser::class => [
            VisitedByProxyUserListener::class,
        ],
        StoreIconsInDatabaseSettingChanged::class => [
            ToggleIconReplicationToDatabase::class,
        ],
    ];

    /**
     * The model observers for your application.
     *
     * @var array<string, string|object|array<int, string|object>>
     */
    // TODO: bind the observer using the ObservedBy attribute (https://laravel.com/docs/11.x/eloquent#defining-observers)
    protected $observers = [
        User::class => [UserObserver::class],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents() : bool
    {
        return false;
    }
}
