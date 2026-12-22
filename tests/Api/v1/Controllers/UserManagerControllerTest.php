<?php

namespace Tests\Api\v1\Controllers;

use Tests\Data\EmailVerificationTestData;
use Tests\Data\WebauthnRecoveryTestData;
use App\Services\WebauthnRecoveryCodeService;
use App\Api\v1\Controllers\UserManagerController;
use App\Api\v1\Resources\UserAuthenticationResource;
use App\Api\v1\Resources\UserManagerResource;
use App\Facades\Settings;
use App\Models\AuthLog;
use App\Models\TwoFAccount;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChangeRequested;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Observers\UserObserver;
use App\Policies\UserPolicy;
use Database\Factories\UserFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(UserManagerController::class)]
#[CoversClass(UserManagerResource::class)]
#[CoversClass(UserAuthenticationResource::class)]
#[CoversClass(User::class)]
#[CoversClass(UserObserver::class)]
#[CoversClass(UserPolicy::class)]
class UserManagerControllerTest extends FeatureTestCase
{
    protected User $admin;

    protected User $user;

    protected User $anotherUser;

    /**
     * @var array
     */
    protected $defaultPreferences;

    private const USERNAME = 'john doe';

    private const EMAIL = 'johndoe@example.org';

    private const PASSWORD = UserFactory::USER_PASSWORD;

    protected function setUp() : void
    {
        parent::setUp();

        $this->admin       = User::factory()->administrator()->create();
        $this->user        = User::factory()->create();
        $this->anotherUser = User::factory()->create();
        TwoFAccount::factory()->for($this->anotherUser)->create();

        foreach (config('2fauth.preferences') as $pref => $value) {
            $this->defaultPreferences[$pref] = config('2fauth.preferences.' . $pref);
        }
    }

    #[Test]
    public function test_all_controller_routes_are_protected_by_admin_middleware()
    {
        $routes = Route::getRoutes()->getRoutes();

        $controllerRoutes = Arr::where($routes, function (\Illuminate\Routing\Route $route, int $key) {
            if (Str::startsWith($route->getActionName(), UserManagerController::class)) {
                return $route;
            }
        });

        foreach ($controllerRoutes as $controllerRoute) {
            $this->assertContains('admin', $controllerRoute->middleware());
        }
    }

    #[Test]
    public function test_index_returns_all_users_with_expected_UserManagerResources() : void
    {
        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users')
            ->assertJsonCount(3)
            ->assertJsonStructure([
                '*' => [
                    'last_seen_at',
                    'created_at',
                ],
            ])
            ->assertJsonFragment([
                'id'                 => $this->user->id,
                'name'               => $this->user->name,
                'email'              => $this->user->email,
                'oauth_provider'     => null,
                'preferences'        => $this->defaultPreferences,
                'is_admin'           => false,
                'twofaccounts_count' => 0,
            ])
            ->assertJsonFragment([
                'id'                 => $this->admin->id,
                'name'               => $this->admin->name,
                'email'              => $this->admin->email,
                'oauth_provider'     => null,
                'preferences'        => $this->defaultPreferences,
                'is_admin'           => true,
                'twofaccounts_count' => 0,
            ])
            ->assertJsonFragment([
                'id'                 => $this->anotherUser->id,
                'name'               => $this->anotherUser->name,
                'email'              => $this->anotherUser->email,
                'oauth_provider'     => null,
                'preferences'        => $this->defaultPreferences,
                'is_admin'           => false,
                'twofaccounts_count' => 1,
            ]);
    }

    #[Test]
    public function test_show_returns_the_expected_UserManagerResource() : void
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id)
            ->assertJson([
                'info' => [
                    'id'                 => $this->user->id,
                    'name'               => $this->user->name,
                    'email'              => $this->user->email,
                    'oauth_provider'     => null,
                    'preferences'        => $this->defaultPreferences,
                    'is_admin'           => false,
                    'twofaccounts_count' => 0,
                ],
                'password_reset'               => null,
                'valid_personal_access_tokens' => 0,
                'webauthn_credentials'         => 0,
            ])
            ->assertJsonStructure([
                'info' => [
                    'last_seen_at',
                    'created_at',
                ],
            ]);
    }

    #[Test]
    public function test_show_returns_forbidden_to_non_admin_user() : void
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->anotherUser->id)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_resetPassword_resets_password_and_sends_password_reset_to_user()
    {
        Notification::fake();

        DB::table(config('auth.passwords.users.table'))->delete();
        $user        = User::factory()->create();
        $oldPassword = $user->password;

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/password/reset')
            ->assertOk();

        $user->refresh();
        $this->assertNotEquals($oldPassword, $user->password);

        $resetToken = DB::table(config('auth.passwords.users.table'))->first();

        $this->assertNotNull($resetToken);
        Notification::assertSentTo($user, ResetPassword::class, function ($notification, $channels) use ($resetToken) {
            return Hash::check($notification->token, $resetToken->token) === true;
        });
    }

    #[Test]
    public function test_resetPassword_revokes_the_personal_access_tokens_of_the_user()
    {
        Notification::fake();

        $user = User::factory()->create();
        $pat  = $this->createPersonalAccessToken($user);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/password/reset')
            ->assertOk();

        $this->assertFalse($this->personalAccessTokenIsAccepted($pat));
    }

    #[Test]
    public function test_resetPassword_of_sso_account_returns_error_and_keeps_password()
    {
        Notification::fake();

        $user        = User::factory()->ssoUser()->create();
        $oldPassword = $user->password;

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/password/reset')
            ->assertStatus(400)
            ->assertJsonStructure(['message', 'reason']);

        $this->assertSame($oldPassword, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_resetPassword_of_sso_account_returns_error_when_sso_is_disabled()
    {
        Notification::fake();
        Settings::set('enableSso', false);

        $user        = User::factory()->ssoUser()->administrator()->create();
        $oldPassword = $user->password;

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/password/reset')
            ->assertStatus(400);

        $this->assertSame($oldPassword, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_createSsoConversionLink_returns_a_link_that_converts_the_account()
    {
        $user = User::factory()->ssoUser()->create(['oauth_id' => '12345']);

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $user->id . '/sso-conversion')
            ->assertOk()
            ->assertJsonStructure(['link', 'expires_in']);

        $this->assertStringStartsWith(config('app.url'), $response->json('link'));
        $this->assertStringContainsString('/user/sso/convert?token=', $response->json('link'));
        $this->assertSame(1, DB::table('sso_conversions')->where('email', $user->email)->count());
    }

    #[Test]
    public function test_createSsoConversionLink_replaces_the_previous_link()
    {
        $user = User::factory()->ssoUser()->create();

        $this->actingAs($this->admin, 'api-guard')->json('POST', '/api/v1/users/' . $user->id . '/sso-conversion')->assertOk();
        $this->actingAs($this->admin, 'api-guard')->json('POST', '/api/v1/users/' . $user->id . '/sso-conversion')->assertOk();

        $this->assertSame(1, DB::table('sso_conversions')->count());
    }

    #[Test]
    public function test_createSsoConversionLink_replaces_the_previous_link_atomically()
    {
        $user              = User::factory()->ssoUser()->create();
        $transactionLevels = [];
        // Tests already run inside a transaction
        $baseLevel = DB::transactionLevel();

        DB::listen(function ($query) use (&$transactionLevels) {
            if (str_starts_with(strtolower($query->sql), 'delete from "sso_conversions"') || str_starts_with(strtolower($query->sql), 'insert into "sso_conversions"')) {
                $transactionLevels[] = DB::transactionLevel();
            }
        });

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $user->id . '/sso-conversion')
            ->assertOk();

        $this->assertNotEmpty($transactionLevels);
        $this->assertGreaterThan($baseLevel, min($transactionLevels));
    }

    #[Test]
    public function test_createSsoConversionLink_purges_expired_links()
    {
        $user = User::factory()->ssoUser()->create();

        DB::table('sso_conversions')->insert([
            ['email' => 'stale-expired@example.org', 'token' => 'x', 'created_at' => now()->subDays(2)],
            ['email' => 'stale-valid@example.org', 'token' => 'y', 'created_at' => now()->subHour()],
        ]);

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $user->id . '/sso-conversion')
            ->assertOk();

        $this->assertDatabaseMissing('sso_conversions', ['email' => 'stale-expired@example.org']);
        $this->assertDatabaseHas('sso_conversions', ['email' => 'stale-valid@example.org']);
        $this->assertDatabaseHas('sso_conversions', ['email' => $user->email]);
    }

    #[Test]
    public function test_createSsoConversionLink_flags_a_placeholder_email()
    {
        $user = User::factory()->ssoUser()->create(['oauth_id' => '12345', 'email' => '12345@github']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $user->id . '/sso-conversion')
            ->assertOk()
            ->assertJsonPath('link', fn ($link) => str_contains($link, 'placeholder=1'));
    }

    #[Test]
    public function test_createSsoConversionLink_is_rejected_for_local_and_administrator_accounts()
    {
        $local = User::factory()->create();
        $admin = User::factory()->ssoUser()->administrator()->create();

        foreach ([$local, $admin] as $target) {
            $this->actingAs($this->admin, 'api-guard')
                ->json('POST', '/api/v1/users/' . $target->id . '/sso-conversion')
                ->assertStatus(400)
                ->assertJsonStructure(['message', 'reason']);
        }

        $this->assertSame(0, DB::table('sso_conversions')->count());
    }

    #[Test]
    public function test_createSsoConversionLink_returns_forbidden_to_non_admin_user()
    {
        $sso = User::factory()->ssoUser()->create();

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/users/' . $sso->id . '/sso-conversion')
            ->assertForbidden();
    }

    #[Test]
    public function test_updateSsoId_sets_the_oauth_id_of_a_non_admin_sso_account()
    {
        $user = User::factory()->ssoUser()->create(['oauth_id' => 'alice']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/sso-id', ['oauth_id' => 'Alice'])
            ->assertOk()
            ->assertJsonPath('info.oauth_id', 'Alice');

        $this->assertSame('Alice', $user->fresh()->oauth_id);
    }

    #[Test]
    public function test_updateSsoId_is_rejected_when_the_oauth_id_is_used_by_another_account_of_the_provider()
    {
        User::factory()->ssoUser()->create(['oauth_id' => 'Alice']);
        $user = User::factory()->ssoUser()->create(['oauth_id' => 'bob']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/sso-id', ['oauth_id' => 'Alice'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('oauth_id');

        $this->assertSame('bob', $user->fresh()->oauth_id);
    }

    #[Test]
    public function test_updateSsoId_accepts_an_oauth_id_that_only_differs_by_case_from_another_account()
    {
        User::factory()->ssoUser()->create(['oauth_id' => 'alice']);
        $user = User::factory()->ssoUser()->create(['oauth_id' => 'bob']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/sso-id', ['oauth_id' => 'Alice'])
            ->assertOk();

        $this->assertSame('Alice', $user->fresh()->oauth_id);
    }

    #[Test]
    public function test_updateSsoId_is_rejected_for_local_and_administrator_accounts()
    {
        $local = User::factory()->create();
        $admin = User::factory()->ssoUser()->administrator()->create(['oauth_id' => 'root']);

        foreach ([$local, $admin] as $target) {
            $this->actingAs($this->admin, 'api-guard')
                ->json('PATCH', '/api/v1/users/' . $target->id . '/sso-id', ['oauth_id' => 'Alice'])
                ->assertStatus(400)
                ->assertJsonStructure(['message', 'reason']);
        }

        $this->assertSame('root', $admin->fresh()->oauth_id);
        $this->assertNull($local->fresh()->oauth_id);
    }

    #[Test]
    public function test_updateSsoId_requires_a_valid_oauth_id()
    {
        $user = User::factory()->ssoUser()->create(['oauth_id' => 'alice']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/sso-id', ['oauth_id' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('oauth_id');

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/sso-id', ['oauth_id' => str_repeat('a', 201)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('oauth_id');
    }

    /**
     * Store an address as is, as the User mutator would lowercase it (accounts registered before it existed)
     */
    private function storeEmailAsIs(User $user, string $email) : void
    {
        DB::table('users')->where('id', $user->id)->update(['email' => $email]);
    }

    #[Test]
    public function test_updateEmail_fails_validation_when_email_is_not_a_string()
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => ['new.address@example.org']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function test_updateEmail_replaces_the_email_right_away_when_verification_is_not_enforced()
    {
        Notification::fake();
        $resetToken = Password::broker()->createToken($this->user);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'New.Address@Example.org'])
            ->assertOk()
            ->assertJsonPath('info.email', 'new.address@example.org')
            ->assertJsonPath('info.pending_email', null);

        $user = $this->user->fresh();
        $this->assertSame('new.address@example.org', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertFalse(Password::broker()->tokenExists($user, $resetToken));
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_updateEmail_replaces_the_email_and_sends_a_verification_link_when_verification_is_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $this->user->emailChangeRequest()->create(['email' => 'user.requested@example.org', 'token' => 'hashed']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'new.address@example.org'])
            ->assertOk()
            ->assertJsonPath('info.email', 'new.address@example.org')
            ->assertJsonPath('info.email_verification_satisfied', false)
            ->assertJsonPath('info.pending_email', null);

        $user = $this->user->fresh();
        $this->assertSame('new.address@example.org', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        // No email change process (needs a session) and no warning of the previous address
        Notification::assertNotSentTo($user, ConfirmEmailChange::class);
        Notification::assertNotSentTo($user, EmailChangeRequested::class);
    }

    #[Test]
    public function test_updateEmail_sends_the_verification_link_to_the_new_address_only()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $oldEmail = $this->user->email;

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'new.address@example.org'])
            ->assertOk();

        Notification::assertSentTo($this->user->fresh(), VerifyEmail::class, function (VerifyEmail $notification, array $channels, User $notifiable) use ($oldEmail) {
            return $notifiable->routeNotificationFor('mail', $notification) === 'new.address@example.org'
                && str_contains($notification->toMail($notifiable)->actionUrl, sha1('new.address@example.org'))
                && ! str_contains($notification->toMail($notifiable)->actionUrl, sha1($oldEmail));
        });
    }

    #[Test]
    public function test_updateEmail_keeps_the_new_address_when_the_verification_mail_cannot_be_sent()
    {
        $this->enforceEmailVerification();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'new.address@example.org'])
            ->assertStatus(424)
            ->assertJsonPath('message', __('error.email_replaced_but_verification_mail_failed'));

        $this->assertSame('new.address@example.org', $this->user->fresh()->email);
        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    #[Test]
    public function test_updateEmail_unblocks_a_user_whose_address_is_the_case_variant_of_another_account()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $u1 = User::factory()->create(['password' => Hash::make('password-of-u1')]);
        $u2 = User::factory()->create(['password' => Hash::make('password-of-u2')]);
        $this->storeEmailAsIs($u1, 'John.Doe@Example.org');
        $this->storeEmailAsIs($u2, 'john.doe@example.org');

        // The login lowercases the address: U1 cannot sign in with its own address while U2 holds the lowercase one
        $this->json('POST', '/user/login', ['email' => 'John.Doe@Example.org', 'password' => 'password-of-u1'])
            ->assertUnauthorized();

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $u1->id . '/email', ['email' => 'Fixed.Address@Example.org'])
            ->assertOk()
            ->assertJsonPath('info.email', 'fixed.address@example.org');

        // The verification link works without any session
        $link = null;
        Notification::assertSentTo($u1->fresh(), VerifyEmail::class, function (VerifyEmail $notification, array $channels, User $notifiable) use (&$link) {
            $link = $notification->toMail($notifiable)->actionUrl;

            return true;
        });
        $this->app['auth']->forgetGuards();
        $this->json('POST', $link)->assertNoContent();
        $this->assertNotNull($u1->fresh()->email_verified_at);

        // And U1 can now sign in with its new address
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web-guard');
        $this->json('POST', '/user/login', ['email' => 'Fixed.Address@Example.org', 'password' => 'password-of-u1'])
            ->assertOk()
            ->assertJsonPath('id', $u1->id);
    }

    #[Test]
    #[DataProvider('provideEnforcementStates')]
    public function test_updateEmail_normalizes_the_case_right_away_and_keeps_the_verification(bool $enforced)
    {
        Notification::fake();
        $this->enforceEmailVerification($enforced);
        $this->storeEmailAsIs($this->user, 'John.Doe@Example.org');
        $verifiedAt = $this->user->fresh()->email_verified_at;
        $resetToken = Password::broker()->createToken($this->user->fresh());

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'John.Doe@Example.org'])
            ->assertOk()
            ->assertJsonPath('info.email', 'john.doe@example.org');

        $user = $this->user->fresh();
        $this->assertSame('john.doe@example.org', DB::table('users')->where('id', $user->id)->value('email'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($verifiedAt->equalTo($user->email_verified_at));
        $this->assertFalse(Password::broker()->tokenExists($user, $resetToken));
        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function provideEnforcementStates() : array
    {
        return [
            'VERIFICATION_ENFORCED'     => [true],
            'VERIFICATION_NOT_ENFORCED' => [false],
        ];
    }

    #[Test]
    public function test_updateEmail_normalization_keeps_a_pending_email_change()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $this->storeEmailAsIs($this->user, 'John.Doe@Example.org');
        $this->user->emailChangeRequest()->create(['email' => 'new.address@example.org', 'token' => 'hashed']);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'john.doe@example.org'])
            ->assertOk()
            ->assertJsonPath('info.pending_email', 'new.address@example.org');
    }

    #[Test]
    public function test_updateEmail_with_the_current_address_changes_nothing()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => strtoupper($this->user->email)])
            ->assertOk()
            ->assertJsonPath('info.pending_email', null);

        $this->assertDatabaseCount('email_change_requests', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_updateEmail_is_rejected_when_another_account_has_the_address_whatever_the_case()
    {
        $other = User::factory()->create(['name' => 'Jane Doe']);
        $this->storeEmailAsIs($other, 'JOHN.DOE@EXAMPLE.ORG');
        $this->storeEmailAsIs($this->user, 'John.Doe@Example.org');

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'john.doe@example.org'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertSame('John.Doe@Example.org', DB::table('users')->where('id', $this->user->id)->value('email'));
    }

    #[Test]
    public function test_updateEmail_names_the_conflicting_account()
    {
        $other = User::factory()->create(['name' => 'Jane Doe']);

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => $other->email])
            ->assertStatus(422);

        $this->assertStringContainsString('#' . $other->id, $response->json('errors.email.0'));
        $this->assertStringContainsString('Jane Doe', $response->json('errors.email.0'));
    }

    #[Test]
    public function test_updateEmail_allows_a_duplicate_to_be_fixed_by_renaming_the_other_account()
    {
        $other = User::factory()->create();
        $this->storeEmailAsIs($other, 'JOHN.DOE@EXAMPLE.ORG');
        $this->storeEmailAsIs($this->user, 'John.Doe@Example.org');

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $other->id . '/email', ['email' => 'jane.doe@example.org'])
            ->assertOk();
        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'john.doe@example.org'])
            ->assertOk();

        $this->assertSame('john.doe@example.org', DB::table('users')->where('id', $this->user->id)->value('email'));
    }

    #[Test]
    #[DataProvider('provideInvalidEmails')]
    public function test_updateEmail_requires_a_valid_email(string $email)
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => $email])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideInvalidEmails() : array
    {
        return [
            'EMPTY'    => [''],
            'MALFORMED' => ['not-an-email'],
            'TOO_LONG' => [str_repeat('a', 190) . '@example.org'],
        ];
    }

    #[Test]
    public function test_updateEmail_applies_the_registration_restriction()
    {
        Settings::set('restrictRegistration', true);
        Settings::set('restrictList', 'allowed@example.org');

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'other@example.org'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'allowed@example.org'])
            ->assertOk();
    }

    #[Test]
    public function test_updateEmail_is_rejected_for_sso_and_administrator_accounts()
    {
        $sso = User::factory()->ssoUser()->create();

        foreach ([$sso, $this->anotherAdmin ?? User::factory()->administrator()->create()] as $target) {
            $email = $target->email;

            $this->actingAs($this->admin, 'api-guard')
                ->json('PATCH', '/api/v1/users/' . $target->id . '/email', ['email' => 'new.address@example.org'])
                ->assertStatus(400)
                ->assertJsonPath('reason', __('error.cannot_edit_this_account_email'));

            $this->assertSame($email, $target->fresh()->email);
        }
    }

    #[Test]
    public function test_updateEmail_is_rejected_when_the_reverse_proxy_guard_is_enabled()
    {
        config(['auth.auth_proxy_headers.user' => 'HTTP_REMOTE_USER', '2fauth.config.trustedProxies' => '127.0.0.1']);
        User::factory()->administrator()->create([
            'name'  => EmailVerificationTestData::PROXY_ADMIN_NAME,
            'email' => EmailVerificationTestData::PROXY_ADMIN_NAME . '@remote',
        ]);
        $this->app['auth']->shouldUse(EmailVerificationTestData::REVERSE_PROXY_GUARD);

        $this->json('PATCH', '/api/v1/users/' . $this->user->id . '/email', ['email' => 'new.address@example.org'], [
            'HTTP_REMOTE_USER' => EmailVerificationTestData::PROXY_ADMIN_NAME,
        ])
            ->assertStatus(400)
            ->assertJsonPath('reason', __('error.cannot_edit_this_account_email'));

        $this->assertNotSame('new.address@example.org', $this->user->fresh()->email);
    }

    #[Test]
    public function test_updateEmail_returns_forbidden_to_non_admin_user()
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->anotherUser->id . '/email', ['email' => 'new.address@example.org'])
            ->assertForbidden();

        $this->assertNotSame('new.address@example.org', $this->anotherUser->fresh()->email);
    }

    #[Test]
    public function test_sendVerificationLink_sends_the_link_to_an_unverified_account()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
            ->assertNoContent();

        Notification::assertSentToTimes($unverified, VerifyEmail::class, 1);
        Notification::assertSentTo($unverified, VerifyEmail::class, function (VerifyEmail $notification, array $channels, User $notifiable) use ($unverified) {
            return $notifiable->routeNotificationFor('mail', $notification) === $unverified->email;
        });
    }

    #[Test]
    public function test_sendVerificationLink_is_not_held_back_by_the_automatic_sending_cooldown()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $unverified = User::factory()->unverified()->create();
        $unverified->sendEmailVerificationNotification();

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
            ->assertNoContent();

        Notification::assertSentToTimes($unverified, VerifyEmail::class, 2);
    }

    #[Test]
    public function test_sendVerificationLink_is_rejected_when_no_verification_is_pending()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $sso = User::factory()->ssoUser()->unverified()->create();

        foreach ([$this->user, $sso] as $target) {
            $this->actingAs($this->admin, 'api-guard')
                ->json('POST', '/api/v1/users/' . $target->id . '/email/verification-link')
                ->assertStatus(400)
                ->assertJsonPath('reason', __('error.no_email_verification_pending'));
        }

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_sendVerificationLink_is_rejected_when_verification_is_not_enforced()
    {
        Notification::fake();
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
            ->assertStatus(400);

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_sendVerificationLink_returns_failed_dependency_when_the_mail_cannot_be_sent()
    {
        $this->enforceEmailVerification();
        $unverified = User::factory()->unverified()->create();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
            ->assertStatus(424)
            ->assertJsonStructure(['message']);
    }

    #[Test]
    public function test_sendVerificationLink_is_throttled()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $unverified = User::factory()->unverified()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->admin, 'api-guard')
                ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
                ->assertNoContent();
        }

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
            ->assertStatus(429);
    }

    #[Test]
    public function test_sendVerificationLink_returns_forbidden_to_non_admin_user()
    {
        Notification::fake();
        $this->enforceEmailVerification();
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/users/' . $unverified->id . '/email/verification-link')
            ->assertForbidden();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_updateSsoId_returns_forbidden_to_non_admin_user()
    {
        $sso = User::factory()->ssoUser()->create(['oauth_id' => 'alice']);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $sso->id . '/sso-id', ['oauth_id' => 'Alice'])
            ->assertForbidden();

        $this->assertSame('alice', $sso->fresh()->oauth_id);
    }

    #[Test]
    public function test_resetPassword_returns_UserManagerResource()
    {
        Notification::fake();

        $user    = User::factory()->create();
        $path    = '/api/v1/users/' . $user->id . '/password/reset';
        $request = Request::create($path, 'PATCH');

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', $path);
        $resources = UserManagerResource::make($user);

        $response->assertExactJson($resources->response($request)->getData(true));
    }

    #[Test]
    public function test_resetPassword_does_not_notify_when_reset_failed_and_returns_error()
    {
        Notification::fake();

        $broker = $this->partialMock(\Illuminate\Auth\Passwords\PasswordBroker::class, function (MockInterface $broker) {
            $broker->shouldReceive('createToken')
                ->andReturn('fakeValue');
            $broker->shouldReceive('reset')
                ->andReturn(false);
        });

        Password::shouldReceive('broker')->andReturn($broker);

        $user = User::factory()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/password/reset')
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
                'reason',
            ]);

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_resetPassword_returns_error_when_notify_send_failed()
    {
        Notification::fake();

        $broker = $this->partialMock(\Illuminate\Auth\Passwords\PasswordBroker::class, function (MockInterface $broker) {
            $broker->shouldReceive('createToken')
                ->andReturn('fakeValue');
            $broker->shouldReceive('reset')
                ->andReturn(Password::PASSWORD_RESET);
            $broker->shouldReceive('sendResetLink')
                ->andReturn('badValue');
        });

        Password::shouldReceive('broker')->andReturn($broker);

        $user = User::factory()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $user->id . '/password/reset')
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
                'reason',
            ]);

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_store_creates_the_user_and_returns_success()
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users', [
                'name'                  => self::USERNAME,
                'email'                 => self::EMAIL,
                'password'              => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
                'is_admin'              => false,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('users', [
            'name'  => self::USERNAME,
            'email' => self::EMAIL,
        ]);
    }

    #[Test]
    public function test_store_sends_a_verification_link_when_verification_is_enforced()
    {
        Notification::fake();
        $this->enforceEmailVerification();

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users', [
                'name'                  => self::USERNAME,
                'email'                 => self::EMAIL,
                'password'              => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
                'is_admin'              => false,
            ])
            ->assertCreated();

        $user = User::where('email', self::EMAIL)->first();

        $this->assertNull($user->email_verified_at);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    #[Test]
    public function test_store_sends_no_verification_link_when_verification_is_not_enforced()
    {
        Notification::fake();

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users', [
                'name'                  => self::USERNAME,
                'email'                 => self::EMAIL,
                'password'              => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
                'is_admin'              => false,
            ])
            ->assertCreated();

        Notification::assertNothingSent();
    }

    #[Test]
    public function test_store_succeeds_even_if_the_verification_mail_cannot_be_sent()
    {
        $this->enforceEmailVerification();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException);

        $this->actingAs($this->admin, 'api-guard')
            ->json('POST', '/api/v1/users', [
                'name'                  => self::USERNAME,
                'email'                 => self::EMAIL,
                'password'              => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
                'is_admin'              => false,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('users', ['email' => self::EMAIL]);
    }

    #[Test]
    public function test_store_returns_UserManagerResource_of_created_user() : void
    {
        $this->freezeTime();

        $path                                    = '/api/v1/users';
        $userDefinition                          = (new UserFactory)->definition();
        $userDefinition['password_confirmation'] = $userDefinition['password'];
        $request                                 = Request::create($path, 'POST');

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('POST', $path, $userDefinition)
            ->assertCreated();

        $user     = User::where('email', $userDefinition['email'])->first();
        $resource = UserManagerResource::make($user);

        $response->assertExactJson($resource->response($request)->getData(true));
    }

    #[Test]
    public function test_store_returns_UserManagerResource_of_created_admin() : void
    {
        $this->freezeTime();

        $path                                    = '/api/v1/users';
        $userDefinition                          = (new UserFactory)->definition();
        $userDefinition['is_admin']              = true;
        $userDefinition['password_confirmation'] = $userDefinition['password'];
        $request                                 = Request::create($path, 'POST');

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('POST', $path, $userDefinition)
            ->assertCreated();

        $user     = User::where('email', $userDefinition['email'])->first();
        $resource = UserManagerResource::make($user);

        $response->assertExactJson($resource->response($request)->getData(true));
    }

    #[Test]
    public function test_store_another_user_returns_forbidden() : void
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/users', [
                'name'                  => self::USERNAME,
                'email'                 => self::EMAIL,
                'password'              => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
                'is_admin'              => false,
            ])
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_revokePATs_flushes_pats()
    {
        $pat      = $this->createPersonalAccessToken($this->user);
        $otherPat = $this->createPersonalAccessToken($this->anotherUser);

        $this->assertTrue($this->personalAccessTokenIsAccepted($pat));

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/pats')
            ->assertNoContent();

        $this->assertFalse($this->personalAccessTokenIsAccepted($pat));
        $this->assertTrue($this->personalAccessTokenIsAccepted($otherPat));
    }

    #[Test]
    public function test_revokePATs_returns_no_content()
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/pats')
            ->assertNoContent();
    }

    #[Test]
    public function test_revokePATs_always_returns_no_content()
    {
        // a fresh user has no token
        $user = User::factory()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $user->id . '/pats')
            ->assertNoContent();
    }

    #[Test]
    public function test_revokeWebauthnCredentials_flushes_credentials()
    {
        DB::table('webauthn_credentials')->insert([
            'id'                   => '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg',
            'authenticatable_type' => \App\Models\User::class,
            'authenticatable_id'   => $this->user->id,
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

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/credentials');

        $this->assertDatabaseMissing('webauthn_credentials', [
            'authenticatable_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_revokeWebauthnCredentials_returns_no_content()
    {
        DB::table('webauthn_credentials')->insert([
            'id'                   => '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg',
            'authenticatable_type' => \App\Models\User::class,
            'authenticatable_id'   => $this->user->id,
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

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/credentials')
            ->assertNoContent();
    }

    #[Test]
    public function test_revokeWebauthnCredentials_always_returns_no_content()
    {
        DB::table('webauthn_credentials')->delete();

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/credentials')
            ->assertNoContent();
    }

    #[Test]
    public function test_revokeWebauthnCredentials_resets_useWebauthnOnly_user_preference()
    {
        $this->user['preferences->useWebauthnOnly'] = true;
        $this->user->save();

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/credentials')
            ->assertNoContent();

        $this->user->refresh();

        $this->assertFalse($this->user->preferences['useWebauthnOnly']);
    }

    #[Test]
    public function test_destroy_returns_no_content()
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $user->id)
            ->assertNoContent();
    }

    #[Test]
    public function test_destroy_the_only_admin_returns_forbidden()
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->admin->id)
            ->assertForbidden();
    }

    #[Test]
    public function test_destroy_another_user_returns_forbidden() : void
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->anotherUser->id)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_promote_changes_admin_status() : void
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/promote', [
                'is_admin' => true,
            ])
            ->assertOk();

        $this->user->refresh();

        $this->assertTrue($this->user->isAdministrator());
    }

    #[Test]
    public function test_promote_sso_account_returns_forbidden_when_sso_is_disabled() : void
    {
        Settings::set('enableSso', false);

        $sso = User::factory()->ssoUser()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $sso->id . '/promote', [
                'is_admin' => true,
            ])
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->assertFalse($sso->fresh()->isAdministrator());
    }

    #[Test]
    public function test_promote_sso_account_succeeds_when_sso_is_enabled() : void
    {
        Settings::set('enableSso', true);

        $sso = User::factory()->ssoUser()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $sso->id . '/promote', [
                'is_admin' => true,
            ])
            ->assertOk();

        $this->assertTrue($sso->fresh()->isAdministrator());
    }

    #[Test]
    public function test_promote_local_account_succeeds_when_sso_is_disabled() : void
    {
        Settings::set('enableSso', false);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->user->id . '/promote', [
                'is_admin' => true,
            ])
            ->assertOk();

        $this->assertTrue($this->user->fresh()->isAdministrator());
    }

    #[Test]
    public function test_promote_returns_UserManagerResource() : void
    {
        $path    = '/api/v1/users/' . $this->user->id . '/promote';
        $request = Request::create($path, 'PUT');

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', $path, [
                'is_admin' => true,
            ]);

        $this->user->refresh();
        $resources = UserManagerResource::make($this->user);

        $response->assertExactJson($resources->response($request)->getData(true));
    }

    #[Test]
    public function test_promote_another_user_returns_forbidden() : void
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->anotherUser->id . '/promote', [
                'is_admin' => true,
            ])
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_demote_returns_UserManagerResource() : void
    {
        $anotherAdmin = User::factory()->administrator()->create();

        $path    = '/api/v1/users/' . $anotherAdmin->id . '/promote';
        $request = Request::create($path, 'PUT');

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', $path, [
                'is_admin' => false,
            ]);

        $anotherAdmin->refresh();
        $resources = UserManagerResource::make($anotherAdmin);

        $response->assertExactJson($resources->response($request)->getData(true));
    }

    #[Test]
    public function test_demote_the_only_admin_returns_forbidden() : void
    {
        $this->assertTrue(User::admins()->count() == 1);

        $this->actingAs($this->admin, 'api-guard')
            ->json('PATCH', '/api/v1/users/' . $this->admin->id . '/promote', [
                'is_admin' => false,
            ])
            ->assertForbidden();
    }

    #[Test]
    public function test_authentications_returns_all_preserved_entries() : void
    {
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastYear()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastSixMonth()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastThreeMonth()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastMonth()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->logoutOnly()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->failedLogin()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications')
            ->assertOk()
            ->assertJsonCount(7);
    }

    #[Test]
    public function test_authentications_does_not_return_old_entries() : void
    {
        AuthLog::factory()->for($this->user, 'authenticatable')->beforeLastYear()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications')
            ->assertOk()
            ->assertJsonCount(0);
    }

    #[Test]
    public function test_authentications_returns_user_entries_only() : void
    {
        AuthLog::factory()->for($this->admin, 'authenticatable')->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->create();

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications')
            ->assertJsonCount(1);

        $userAuthLog = AuthLog::find($response->getData()[0]->id);
        $this->assertEquals($userAuthLog->authenticatable_id, $this->user->id);
    }

    #[Test]
    public function test_authentications_returns_expected_resource() : void
    {
        AuthLog::factory()->for($this->user, 'authenticatable')->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications')
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'ip_address',
                    'user_agent',
                    'browser',
                    'platform',
                    'device',
                    'login_at',
                    'logout_at',
                    'login_successful',
                    'duration',
                    'login_method',
                ],
            ]);
    }

    #[Test]
    public function test_authentications_returns_resource_with_timezoned_dates() : void
    {
        $timezone                             = 'Europe/Paris';
        $this->admin['preferences->timezone'] = $timezone;
        $this->admin->save();

        $now          = now();
        $timezonedNow = now($timezone);

        AuthLog::factory()->for($this->user, 'authenticatable')->create([
            'login_at'  => $now,
            'logout_at' => $now,
        ]);

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications');

        $login_at  = Carbon::parse($response->getData()[0]->login_at);
        $logout_at = Carbon::parse($response->getData()[0]->logout_at);

        $this->assertTrue($login_at->isSameHour($timezonedNow));
        $this->assertTrue($login_at->isSameMinute($timezonedNow));
        $this->assertTrue($logout_at->isSameHour($timezonedNow));
        $this->assertTrue($logout_at->isSameMinute($timezonedNow));
    }

    #[Test]
    public function test_authentications_returns_loginless_entries() : void
    {
        $this->logUserOut();

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications')
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'login_at' => null,
            ]);
    }

    #[Test]
    public function test_authentications_returns_logoutless_entries() : void
    {
        $this->logUserIn();

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications')
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'logout_at' => null,
            ]);
    }

    #[Test]
    public function test_authentications_returns_failed_entry() : void
    {
        $this->json('POST', '/user/login', [
            'email'    => $this->user->email,
            'password' => 'wrong_password',
        ]);

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=1')
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'login_successful' => false,
            ]);
    }

    #[Test]
    public function test_authentications_returns_last_month_entries() : void
    {
        $this->travel(-2)->months();
        $this->logUserInAndOut();
        $this->travelBack();
        $this->logUserIn();

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=1')
            ->assertJsonCount(1);

        $this->assertTrue(Carbon::parse($response->getData()[0]->login_at)->isSameDay(now()));
    }

    #[Test]
    public function test_authentications_returns_last_three_months_entries() : void
    {
        $this->travel(-100)->days();
        $this->logUserInAndOut();
        $this->travelBack();
        $this->travel(-80)->days();
        $this->logUserIn();
        $this->travelBack();

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=3')
            ->assertJsonCount(1);

        $this->assertTrue(Carbon::parse($response->getData()[0]->login_at)->isSameDay(now()->subDays(80)));
    }

    #[Test]
    public function test_authentications_returns_last_six_months_entries() : void
    {
        $this->travel(-7)->months();
        $this->logUserInAndOut();
        $this->travelBack();
        $this->travel(-5)->months();
        $this->logUserIn();
        $this->travelBack();

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=6')
            ->assertJsonCount(1);

        $this->assertTrue(Carbon::parse($response->getData()[0]->login_at)->isSameDay(now()->subMonths(5)));
    }

    #[Test]
    public function test_authentications_returns_last_year_entries() : void
    {
        $this->travel(-13)->months();
        $this->logUserInAndOut();
        $this->travelBack();
        $this->travel(-11)->months();
        $this->logUserIn();
        $this->travelBack();

        $response = $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=12')
            ->assertJsonCount(1);

        $this->assertTrue(Carbon::parse($response->getData()[0]->login_at)->isSameDay(now()->subMonths(11)));
    }

    #[Test]
    #[DataProvider('LimitProvider')]
    public function test_authentications_returns_limited_entries(int $limit) : void
    {
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastYear()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastSixMonth()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastThreeMonth()->create();
        AuthLog::factory()->for($this->user, 'authenticatable')->duringLastMonth()->create();

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?limit=' . $limit)
            ->assertOk()
            ->assertJsonCount($limit);
    }

    /**
     * Provide various limits
     */
    public static function LimitProvider()
    {
        return [
            'limited to 1' => [1],
            'limited to 2' => [2],
            'limited to 3' => [3],
            'limited to 4' => [4],
        ];
    }

    #[Test]
    public function test_authentications_returns_expected_ip_and_useragent_chunks() : void
    {
        AuthLog::factory()->for($this->user, 'authenticatable')->create([
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:109.0) Gecko/20100101 Firefox/115.0',
        ]);

        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=1')
            ->assertJsonFragment([
                'ip_address' => '127.0.0.1',
                'browser'    => 'Firefox',
                'platform'   => 'Windows',
                'device'     => 'desktop',
            ]);
    }

    #[Test]
    #[DataProvider('invalidQueryParameterProvider')]
    public function test_authentications_with_invalid_limit_returns_validation_error(string $limit) : void
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?limit=' . $limit)
            ->assertInvalid(['limit']);
    }

    #[Test]
    #[DataProvider('invalidQueryParameterProvider')]
    public function test_authentications_with_invalid_period_returns_validation_error(string $period) : void
    {
        $this->actingAs($this->admin, 'api-guard')
            ->json('GET', '/api/v1/users/' . $this->user->id . '/authentications?period=' . $period)
            ->assertInvalid(['period']);
    }

    /**
     * Provide various invalid value to test query parameter
     */
    public static function invalidQueryParameterProvider()
    {
        return [
            'empty'   => [''],
            'null'    => ['null'],
            'boolean' => ['true'],
            'string'  => ['string'],
            'array'   => ['[]'],
        ];
    }

    /**
     * Makes a request to login the user in
     */
    protected function logUserIn() : void
    {
        $this->json('POST', '/user/login', [
            'email'    => $this->user->email,
            'password' => self::PASSWORD,
        ]);
    }

    /**
     * Makes a request to login the user out
     */
    protected function logUserOut() : void
    {
        $this->actingAs($this->user, 'web-guard')
            ->json('GET', '/user/logout');
    }

    /**
     * Makes a request to login the user out
     */
    protected function logUserInAndOut() : void
    {
        $this->logUserIn();
        $this->logUserOut();
    }

    #[Test]
    public function test_revokeWebauthnCredentials_purges_the_recovery_codes()
    {
        $this->registerSecurityDevice($this->user, WebauthnRecoveryTestData::CREDENTIAL_ID);
        (new WebauthnRecoveryCodeService)->generateFor($this->user);

        $this->actingAs($this->admin, 'api-guard')
            ->json('DELETE', '/api/v1/users/' . $this->user->id . '/credentials')
            ->assertNoContent();

        $this->assertSame(0, $this->user->webauthnRecoveryCodes()->count());
    }
}
