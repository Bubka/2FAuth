<?php

namespace Tests\Api\v1\Controllers;

use App\Api\v1\Controllers\TwoFAccountController;
use App\Api\v1\Requests\TwoFAccountDynamicRequest;
use App\Api\v1\Requests\TwoFAccountFavoriteRequest;
use App\Api\v1\Requests\TwoFAccountUpdateRequest;
use App\Api\v1\Resources\TwoFAccountCollection;
use App\Api\v1\Resources\TwoFAccountExportCollection;
use App\Api\v1\Resources\TwoFAccountExportResource;
use App\Api\v1\Resources\TwoFAccountReadResource;
use App\Api\v1\Resources\TwoFAccountStoreResource;
use App\Events\OtpGenerated;
use App\Facades\Groups;
use App\Facades\IconStore;
use App\Facades\Settings;
use App\Facades\TwoFAccounts;
use App\Models\Group;
use App\Models\TwoFAccount;
use App\Models\TwoFAccountShare;
use App\Models\User;
use App\Policies\TwoFAccountPolicy;
use App\Providers\MigrationServiceProvider;
use App\Providers\TwoFAuthServiceProvider;
use App\Services\LogoLib\TfaLogoLib;
use App\Services\TwoFAccountShareService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Classes\LocalFile;
use Tests\Data\CommonDataProvider;
use Tests\Data\HttpRequestTestData;
use Tests\Data\MigrationTestData;
use Tests\Data\OtpTestData;
use Tests\FeatureTestCase;

/**
 * TwoFAccountControllerTest test class
 */
#[CoversClass(TwoFAccountController::class)]
#[CoversClass(TwoFAccountCollection::class)]
#[CoversClass(TwoFAccountReadResource::class)]
#[CoversClass(TwoFAccountStoreResource::class)]
#[CoversClass(TwoFAccountExportResource::class)]
#[CoversClass(TwoFAccountExportCollection::class)]
#[CoversClass(MigrationServiceProvider::class)]
#[CoversClass(TwoFAuthServiceProvider::class)]
#[CoversClass(TwoFAccountPolicy::class)]
#[CoversClass(TwoFAccountUpdateRequest::class)]
#[CoversClass(TwoFAccountDynamicRequest::class)]
#[CoversClass(TwoFAccountFavoriteRequest::class)]
class TwoFAccountControllerTest extends FeatureTestCase
{
    protected User $user;

    protected User $anotherUser;

    protected Group $userGroupA;

    protected Group $userGroupB;

    protected Group $anotherUserGroupA;

    protected Group $anotherUserGroupB;

    protected TwoFAccount $twofaccountA;

    protected TwoFAccount $twofaccountB;

    protected TwoFAccount $twofaccountC;

    protected TwoFAccount $twofaccountD;

    protected TwoFAccount $twofaccountE;

    private const DEFAULT_USER_PASSWORD = UserFactory::USER_PASSWORD;

    private const VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET = [
        'id',
        'group_id',
        'service',
        'account',
        'icon',
        'otp_type',
        'digits',
        'algorithm',
        'period',
        'counter',
    ];

    private const VALID_RESOURCE_STRUCTURE_WITH_SECRET = [
        'id',
        'group_id',
        'service',
        'account',
        'icon',
        'otp_type',
        'secret',
        'digits',
        'algorithm',
        'period',
        'counter',
    ];

    private const VALID_OTP_RESOURCE_STRUCTURE_FOR_TOTP = [
        'generated_at',
        'otp_type',
        'password',
        'period',
    ];

    private const VALID_EMBEDDED_OTP_RESOURCE_STRUCTURE_FOR_TOTP = [
        'generated_at',
        'password',
        'next_password',
    ];

    private const VALID_OTP_RESOURCE_STRUCTURE_FOR_HOTP = [
        'otp_type',
        'password',
        'counter',
    ];

    private const VALID_RESOURCE_STRUCTURE_WITH_OTP = [
        'id',
        'group_id',
        'service',
        'account',
        'icon',
        'otp_type',
        'secret',
        'digits',
        'algorithm',
        'period',
        'counter',
        'otp' => self::VALID_EMBEDDED_OTP_RESOURCE_STRUCTURE_FOR_TOTP,
    ];

    private const VALID_COLLECTION_RESOURCE_STRUCTURE_WITH_OTP = [
        'id',
        'group_id',
        'service',
        'account',
        'icon',
        'otp_type',
        'digits',
        'algorithm',
        'period',
        'counter',
        'otp' => self::VALID_EMBEDDED_OTP_RESOURCE_STRUCTURE_FOR_TOTP,
    ];

    private const VALID_EXPORT_STRUTURE = [
        'app',
        'schema',
        'datetime',
        'data' => [
            '*' => [
                'otp_type',
                'account',
                'service',
                'icon',
                'icon_mime',
                'icon_file',
                'secret',
                'digits',
                'algorithm',
                'period',
                'counter',
                'legacy_uri',
            ],
        ],
    ];

    private const VALID_EXPORT_AS_URIS_STRUTURE = [
        'app',
        'datetime',
        'data' => [
            '*' => [
                'uri',
            ],
        ],
    ];

    private const JSON_FRAGMENTS_FOR_CUSTOM_TOTP = [
        'service'   => OtpTestData::SERVICE,
        'account'   => OtpTestData::ACCOUNT,
        'otp_type'  => 'totp',
        'secret'    => OtpTestData::SECRET,
        'digits'    => OtpTestData::DIGITS_CUSTOM,
        'algorithm' => OtpTestData::ALGORITHM_CUSTOM,
        'period'    => OtpTestData::PERIOD_CUSTOM,
        'counter'   => null,
    ];

    private const JSON_FRAGMENTS_FOR_DEFAULT_TOTP = [
        'service'   => null,
        'account'   => OtpTestData::ACCOUNT,
        'otp_type'  => 'totp',
        'secret'    => OtpTestData::SECRET,
        'digits'    => OtpTestData::DIGITS_DEFAULT,
        'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
        'period'    => OtpTestData::PERIOD_DEFAULT,
        'counter'   => null,
    ];

    private const JSON_FRAGMENTS_FOR_CUSTOM_HOTP = [
        'service'   => OtpTestData::SERVICE,
        'account'   => OtpTestData::ACCOUNT,
        'otp_type'  => 'hotp',
        'secret'    => OtpTestData::SECRET,
        'digits'    => OtpTestData::DIGITS_CUSTOM,
        'algorithm' => OtpTestData::ALGORITHM_CUSTOM,
        'period'    => null,
        'counter'   => OtpTestData::COUNTER_CUSTOM,
    ];

    private const JSON_FRAGMENTS_FOR_DEFAULT_HOTP = [
        'service'   => null,
        'account'   => OtpTestData::ACCOUNT,
        'otp_type'  => 'hotp',
        'secret'    => OtpTestData::SECRET,
        'digits'    => OtpTestData::DIGITS_DEFAULT,
        'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
        'period'    => null,
        'counter'   => OtpTestData::COUNTER_DEFAULT,
    ];

    private const ARRAY_OF_INVALID_PARAMETERS = [
        'account'  => null,
        'otp_type' => 'totp',
        'secret'   => OtpTestData::SECRET,
    ];

    protected function setUp() : void
    {
        parent::setUp();

        Storage::fake('icons');
        Storage::fake('iconPacks');
        Storage::fake('logos');

        Http::preventStrayRequests();

        Http::fake([
            CommonDataProvider::TFA_URL                      => Http::response(HttpRequestTestData::SVG_LOGO_BODY, 200),
            CommonDataProvider::SELFH_URL                    => Http::response(HttpRequestTestData::SVG_LOGO_BODY, 200),
            CommonDataProvider::DASHBOARDICONS_URL           => Http::response(HttpRequestTestData::SVG_LOGO_BODY, 200),
            TfaLogoLib::TFA_JSON_URL                         => Http::response(HttpRequestTestData::TFA_JSON_BODY, 200),
            'example.com/*'                                  => Http::response(null, 400),
        ]);

        $this->user       = User::factory()->create();
        $this->userGroupA = Group::factory()->for($this->user)->create();
        $this->userGroupB = Group::factory()->for($this->user)->create();

        $this->twofaccountA = $this->createTwofaccountInGroup($this->user, $this->userGroupA);
        $this->twofaccountB = $this->createTwofaccountInGroup($this->user, $this->userGroupA);

        $this->anotherUser       = User::factory()->create();
        $this->anotherUserGroupA = Group::factory()->for($this->anotherUser)->create();
        $this->anotherUserGroupB = Group::factory()->for($this->anotherUser)->create();

        $this->twofaccountC = $this->createTwofaccountInGroup($this->anotherUser, $this->anotherUserGroupA);
        $this->twofaccountD = $this->createTwofaccountInGroup($this->anotherUser, $this->anotherUserGroupB);
        $this->twofaccountE = $this->createTwofaccountInGroup($this->anotherUser, $this->anotherUserGroupB);
    }

    #[Test]
    public function test_user_can_favorite_and_unfavorite_a_visible_twofaccount()
    {
        $url = '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/favorite';

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', $url, ['is_favorite' => true])
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseHas('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountA->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', $url, ['is_favorite' => true])
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseCount('twofaccount_user_favorites', 1);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', $url, ['is_favorite' => false])
            ->assertOk()
            ->assertJsonPath('is_favorite', false);

        $this->assertDatabaseMissing('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountA->id,
        ]);
    }

    #[Test]
    public function test_user_can_favorite_a_twofaccount_shared_directly_with_them()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/favorite', ['is_favorite' => true])
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseHas('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountC->id,
        ]);
    }

    #[Test]
    public function test_user_can_favorite_a_twofaccount_shared_with_all_users()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope'               => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/favorite', ['is_favorite' => true])
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseHas('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountC->id,
        ]);

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_deleting_owned_twofaccount_removes_users_favorite()
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/favorite', ['is_favorite' => true])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/' . $this->twofaccountA->id)
            ->assertNoContent();

        $this->assertDatabaseMissing('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountA->id,
        ]);
    }

    #[Test]
    public function test_deleting_borrowed_twofaccount_removes_borrowers_favorite()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/favorite', ['is_favorite' => true])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertNoContent();

        $this->assertDatabaseMissing('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountC->id,
        ]);
    }

    #[Test]
    public function test_user_cannot_favorite_twofaccount_of_another_user()
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/favorite', ['is_favorite' => true])
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);

        $this->assertDatabaseMissing('twofaccount_user_favorites', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountC->id,
        ]);
    }

    #[Test]
    public function test_favorite_request_requires_a_boolean_status()
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/favorite', ['is_favorite' => 'favorite'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_favorite');
    }

    #[Test]
    public function test_favorite_missing_twofaccount_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/1000/favorite', ['is_favorite' => true])
            ->assertNotFound();
    }

    #[Test]
    #[DataProvider('validResourceStructureProvider')]
    public function test_index_returns_user_twofaccounts_only(string $urlParameter, array $expected)
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts' . $urlParameter)
            ->assertOk()
            ->assertJsonCount(2, $key = null)
            ->assertJsonStructure([
                '*' => $expected,
            ])
            ->assertJsonFragment([
                'id' => $this->twofaccountA->id,
            ])
            ->assertJsonFragment([
                'id' => $this->twofaccountB->id,
            ])
            ->assertJsonMissing([
                'id' => $this->twofaccountC->id,
            ])
            ->assertJsonMissing([
                'id' => $this->twofaccountD->id,
            ]);
    }

    /**
     * Provide data for index tests
     */
    public static function validResourceStructureProvider()
    {
        return [
            'VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET' => [
                '',
                self::VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET,
            ],
            'VALID_RESOURCE_STRUCTURE_WITH_SECRET' => [
                '?withSecret=1',
                self::VALID_RESOURCE_STRUCTURE_WITH_SECRET,
            ],
            'VALID_COLLECTION_RESOURCE_STRUCTURE_WITH_OTP' => [
                '?withOtp=1',
                self::VALID_COLLECTION_RESOURCE_STRUCTURE_WITH_OTP,
            ],
        ];
    }

    #[Test]
    public function test_index_returns_user_accounts_with_given_ids()
    {
        $response = $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts?ids=' . $this->twofaccountC->id . ',' . $this->twofaccountE->id)
            ->assertOk()
            ->assertJsonCount(2, $key = null)
            ->assertJsonStructure([
                '*' => self::VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET,
            ])
            ->assertJsonFragment([
                'id' => $this->twofaccountC->id,
            ])
            ->assertJsonFragment([
                'id' => $this->twofaccountE->id,
            ]);
    }

    #[Test]
    public function test_index_returns_only_user_accounts_in_given_ids()
    {
        $response = $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts?ids=' . $this->twofaccountA->id . ',' . $this->twofaccountE->id)
            ->assertOk()
            ->assertJsonCount(1, $key = null)
            ->assertJsonStructure([
                '*' => self::VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET,
            ])
            ->assertJsonMissing([
                'id' => $this->twofaccountA->id,
            ])
            ->assertJsonFragment([
                'id' => $this->twofaccountE->id,
            ]);
    }

    #[Test]
    public function test_index_includes_accounts_shared_with_authenticated_user()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonCount(3, $key = null)
            ->assertJsonFragment([
                'id' => $this->twofaccountC->id,
            ])
            ->assertJsonFragment([
                'is_borrowed' => true,
                'borrowed_by' => $this->anotherUser->name,
            ])
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    #[Test]
    public function test_index_excludes_shared_accounts_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonCount(2, $key = null)
            ->assertJsonMissing([
                'id' => $this->twofaccountC->id,
            ]);
            
        Settings::set('enableSharing', true);
    }

    #[Test]
    public function test_index_returns_accounts_with_user_shared_ones_identified()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonFragment([
                'is_shared' => true,
            ])
            ->assertJsonMissingPath('is_shared_with_all')
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by');
    }

    #[Test]
    public function test_index_returns_accounts_with_shared_with_all_ones_identified()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonFragment([
                'is_shared_with_all' => true,
            ])
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by');

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_index_does_not_return_accounts_with_shared_with_all_ones_identified()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonMissingPath('is_shared_with_all')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by');
    }

    #[Test]
    public function test_orphan_accounts_are_reassign_to_the_only_user()
    {
        Config::set('2fauth.config.trustedProxies', '127.0.0.1');

        $this->anotherUser->delete();
        $this->twofaccountA->user_id = null;
        $this->twofaccountA->save();

        $this->assertCount(1, User::all());
        $this->assertNull($this->twofaccountA->user_id);
        $this->assertCount(1, TwoFAccount::orphans()->get());

        $this->actingAs($this->user, 'reverse-proxy-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk();

        $this->twofaccountA->refresh();

        $this->assertNotNull($this->twofaccountA->user_id);
    }

    #[Test]
    public function test_show_returns_twofaccount_resource_without_secret()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id)
            ->assertOk()
            ->assertJsonStructure(self::VALID_RESOURCE_STRUCTURE_WITH_SECRET);
    }

    #[Test]
    public function test_show_returns_twofaccount_resource_with_secret()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withSecret=1')
            ->assertOk()
            ->assertJsonStructure(self::VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET);
    }

    // #[Test]
    // public function test_show_twofaccount_with_indeciphered_data_returns_replaced_data()
    // {
    //     $dbEncryptionService = resolve('App\Services\DbEncryptionService');
    //     $dbEncryptionService->setTo(true);

    //     $twofaccount = TwoFAccount::factory()->create();

    //     DB::table('twofaccounts')
    //         ->where('id', $twofaccount->id)
    //         ->update([
    //             'secret' => '**encrypted**',
    //             'account' => '**encrypted**',
    //         ]);

    //     $response = $this->actingAs($this->user, 'api-guard')
    //         ->json('GET', '/api/v1/twofaccounts/' . $twofaccount->id)
    //         ->assertJsonFragment([
    //             'secret' => '*indecipherable*',
    //             'account' => '*indecipherable*',
    //         ]);
    // }

    #[Test]
    public function test_show_returns_twofaccount_resource_with_otp()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=1')
            ->assertOk()
            ->assertJsonStructure(self::VALID_RESOURCE_STRUCTURE_WITH_OTP);
    }

    #[Test]
    public function test_show_ignores_client_supplied_timestamp_when_returning_otp()
    {
        $clientTimestamp = time() + 86400;
        $before          = time();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=1&at=' . $clientTimestamp)
            ->assertOk();

        $after = time();

        $this->assertGreaterThanOrEqual($before, $response->json('otp.generated_at'));
        $this->assertLessThanOrEqual($after, $response->json('otp.generated_at'));
    }

    #[Test]
    public function test_show_shared_twofaccount_ignores_client_supplied_timestamp_when_returning_otp()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $clientTimestamp = time() + 2592000;
        $before          = time();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '?withOtp=1&at=' . $clientTimestamp)
            ->assertOk();

        $after = time();

        $this->assertGreaterThanOrEqual($before, $response->json('otp.generated_at'));
        $this->assertLessThanOrEqual($after, $response->json('otp.generated_at'));
    }

    #[Test]
    public function test_index_ignores_client_supplied_timestamp_when_returning_otp()
    {
        $clientTimestamp = time() + 86400;
        $before          = time();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts?withOtp=1&at=' . $clientTimestamp)
            ->assertOk();

        $after = time();

        $this->assertGreaterThanOrEqual($before, $response->json('0.otp.generated_at'));
        $this->assertLessThanOrEqual($after, $response->json('0.otp.generated_at'));
    }

    #[Test]
    public function test_show_returns_twofaccount_resource_without_otp()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=0')
            ->assertOk()
            ->assertJsonStructure(self::VALID_RESOURCE_STRUCTURE_WITHOUT_SECRET);
    }

    #[Test]
    public function test_show_missing_twofaccount_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/1000')
            ->assertNotFound()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_show_twofaccount_of_another_user_is_forbidden()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_show_twofaccount_shared_with_user_returns_resource_without_secret()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '?withSecret=1')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $this->twofaccountC->id,
            ])
            ->assertJsonMissingPath('secret');
    }

    #[Test]
    public function test_show_twofaccount_shared_with_user_returns_resource_with_sharing_info()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->user->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=0')
            ->assertOk()
            ->assertJsonPath('is_borrowed', true)
            ->assertJsonPath('borrowed_by', $this->user->name)
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    #[Test]
    public function test_show_shared_twofaccount_returns_forbidden_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->user->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id)
            ->assertForbidden();

        Settings::set('enableSharing', true);
    }

    #[Test]
    public function test_show_twofaccount_shared_with_user_returns_requester_group_assignment()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->user->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('POST', '/api/v1/groups/' . $this->anotherUserGroupB->id . '/assign', [
                'ids' => [$this->twofaccountA->id],
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=0')
            ->assertOk()
            ->assertJsonPath('group_id', $this->anotherUserGroupB->id);
    }

    #[Test]
    public function test_show_twofaccount_shared_by_user_returns_resource_with_sharing_info()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->user->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=0')
            ->assertOk()
            ->assertJsonPath('is_shared', true)
            ->assertJsonMissingPath('is_shared_with_all')
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by');
    }

    #[Test]
    public function test_show_twofaccount_not_shared_with_user_returns_resource_without_sharing_info()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '?withOtp=0')
            ->assertOk()
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    #[Test]
    public function test_show_owner_can_request_secret_explicitly()
    {
        $response = $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '?withSecret=1')
            ->assertOk()
            ->assertJsonPath('id', $this->twofaccountC->id)
            ->assertJsonPath('secret', $this->twofaccountC->secret);
    }

    #[Test]
    #[DataProvider('accountCreationProvider')]
    public function test_store_without_encryption_returns_success_with_consistent_resource_structure(array $payload, array $expected)
    {
        Settings::set('useEncryption', false);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', $payload)
            ->assertCreated()
            ->assertJsonStructure(self::VALID_RESOURCE_STRUCTURE_WITH_SECRET)
            ->assertJsonFragment($expected)
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    #[Test]
    #[DataProvider('accountCreationProvider')]
    public function test_store_with_encryption_returns_success_with_consistent_resource_structure(array $payload, array $expected)
    {
        Settings::set('useEncryption', true);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', $payload)
            ->assertCreated()
            ->assertJsonStructure(self::VALID_RESOURCE_STRUCTURE_WITH_SECRET)
            ->assertJsonFragment($expected)
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    /**
     * Provide data for TwoFAccount store tests
     */
    public static function accountCreationProvider()
    {
        return [
            'TOTP_FULL_CUSTOM_URI' => [
                [
                    'uri' => OtpTestData::TOTP_FULL_CUSTOM_URI,
                ],
                self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP,
            ],
            'TOTP_SHORT_URI' => [
                [
                    'uri' => OtpTestData::TOTP_SHORT_URI,
                ],
                self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP,
            ],
            'ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP' => [
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP,
            ],
            'ARRAY_OF_MINIMUM_VALID_PARAMETERS_FOR_TOTP' => [
                OtpTestData::ARRAY_OF_MINIMUM_VALID_PARAMETERS_FOR_TOTP,
                self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP,
            ],
            'HOTP_FULL_CUSTOM_URI' => [
                [
                    'uri' => OtpTestData::HOTP_FULL_CUSTOM_URI,
                ],
                self::JSON_FRAGMENTS_FOR_CUSTOM_HOTP,
            ],
            'HOTP_SHORT_URI' => [
                [
                    'uri' => OtpTestData::HOTP_SHORT_URI,
                ],
                self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP,
            ],
            'ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_HOTP' => [
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_HOTP,
                self::JSON_FRAGMENTS_FOR_CUSTOM_HOTP,
            ],
            'ARRAY_OF_MINIMUM_VALID_PARAMETERS_FOR_HOTP' => [
                OtpTestData::ARRAY_OF_MINIMUM_VALID_PARAMETERS_FOR_HOTP,
                self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP,
            ],
        ];
    }

    #[Test]
    public function test_store_with_invalid_uri_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', [
                'uri' => OtpTestData::INVALID_OTPAUTH_URI,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_store_assigns_created_account_to_provided_groupid()
    {
        // Set the default group to No group
        $this->user['preferences->defaultGroup'] = 0;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => $this->userGroupA->id]
            ))
            ->assertJsonFragment([
                'group_id' => $this->userGroupA->id,
            ]);
    }

    #[Test]
    public function test_store_does_not_assign_to_provided_groupid_when_race_condition_occurs()
    {
        Groups::shouldReceive('assign')
            ->andThrow(ModelNotFoundException::class);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => $this->userGroupA->id]
            ))
            ->assertCreated()
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_store_with_assignement_to_missing_groupid_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => 9999999]
            ))
            ->assertJsonValidationErrorFor('group_id');
    }

    #[Test]
    public function test_store_with_assignement_to_null_groupid_does_not_assign_account_to_group()
    {
        // Set the default group to No group
        $this->user['preferences->defaultGroup'] = 0;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => null]
            ))
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_store_with_assignement_to_null_groupid_is_overriden_by_specific_default_group()
    {
        // Set the default group to a specific group
        $this->user['preferences->defaultGroup'] = $this->userGroupA->id;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => null]
            ))
            ->assertJsonFragment([
                'group_id' => $this->user->preferences['defaultGroup'],
            ]);
    }

    #[Test]
    public function test_store_with_assignement_to_zero_groupid_overrides_specific_default_group()
    {
        // Set the default group to a specific group
        $this->user['preferences->defaultGroup'] = $this->userGroupA->id;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => 0]
            ))
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_store_with_assignement_to_provided_groupid_overrides_specific_default_group()
    {
        // Set the default group to a specific group
        $this->user['preferences->defaultGroup'] = $this->userGroupA->id;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => $this->userGroupB->id]
            ))
            ->assertJsonFragment([
                'group_id' => $this->userGroupB->id,
            ]);
    }

    #[Test]
    public function test_store_assigns_created_account_when_default_group_is_a_specific_one()
    {
        // Set the default group to a specific one
        $this->user['preferences->defaultGroup'] = $this->userGroupA->id;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', [
                'uri' => OtpTestData::TOTP_SHORT_URI,
            ])
            ->assertJsonFragment([
                'group_id' => $this->user->preferences['defaultGroup'],
            ]);
    }

    #[Test]
    public function test_store_assigns_created_account_when_default_group_is_the_active_one()
    {
        // Set the default group to be the active one
        $this->user['preferences->defaultGroup'] = -1;
        // Set the active group
        $this->user['preferences->activeGroup'] = $this->userGroupA->id;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', [
                'uri' => OtpTestData::TOTP_SHORT_URI,
            ])
            ->assertJsonFragment([
                'group_id' => $this->user->preferences['activeGroup'],
            ]);
    }

    #[Test]
    public function test_store_does_not_assign_created_account_when_active_group_is_pseudo_group()
    {
        // Set the default group to be the active one
        $this->user['preferences->defaultGroup'] = -1;
        // Set the active group to a pseudo one
        $this->user['preferences->activeGroup'] = -2;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', [
                'uri' => OtpTestData::TOTP_SHORT_URI,
            ])
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_store_assigns_created_account_when_default_group_is_no_group()
    {
        // Set the default group to No group
        $this->user['preferences->defaultGroup'] = 0;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', [
                'uri' => OtpTestData::TOTP_SHORT_URI,
            ])
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_store_assigns_created_account_when_default_group_does_not_exist()
    {
        // Set the default group to a non-existing one
        $this->user['preferences->defaultGroup'] = 1000;
        $this->user->save();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts', [
                'uri' => OtpTestData::TOTP_SHORT_URI,
            ])
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_store_with_malformed_utf8_label_returns_validation_error_and_persists_nothing()
    {
        $count = TwoFAccount::count();

        $this->actingAs($this->user, 'api-guard')
            ->call('POST', '/api/v1/twofaccounts', array_merge(OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP, [
                'account' => OtpTestData::ACCOUNT_WITH_INVALID_UTF8,
            ]), [], [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['account']);

        $this->assertDatabaseCount('twofaccounts', $count);
    }

    #[Test]
    public function test_update_with_malformed_utf8_label_returns_validation_error_and_keeps_original_label()
    {
        $original = $this->twofaccountA->account;

        $this->actingAs($this->user, 'api-guard')
            ->call('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP, [
                'service' => OtpTestData::ACCOUNT_WITH_INVALID_UTF8,
            ]), [], [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['service']);

        $this->assertSame($original, $this->twofaccountA->refresh()->account);
    }

    #[Test]
    public function test_index_with_legacy_malformed_utf8_label_returns_success()
    {
        DB::table('twofaccounts')->where('id', $this->twofaccountA->id)->update(['account' => OtpTestData::ACCOUNT_WITH_INVALID_UTF8]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonFragment(['account' => OtpTestData::ACCOUNT_SCRUBBED]);
    }

    #[Test]
    public function test_update_totp_returns_success_with_updated_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP)
            ->assertOk()
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP)
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    #[Test]
    public function test_update_hotp_returns_success_with_updated_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_HOTP)
            ->assertOk()
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_CUSTOM_HOTP)
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }

    #[Test]
    public function test_update_missing_twofaccount_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/1000', OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP)
            ->assertNotFound();
    }

    #[Test]
    public function test_update_twofaccount_cannot_change_owner()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ["user_id" => $this->anotherUser->id]
            ))
            ->assertOk();

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountA->id,
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_update_with_assignement_to_null_group_returns_success_with_updated_resource()
    {
        $this->assertDatabaseHas('twofaccount_group_assignments', [
            'twofaccount_id' => $this->twofaccountA->id,
            'user_id'        => $this->user->id,
            'group_id'       => $this->userGroupA->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => null]
            ))
            ->assertOk()
            ->assertJsonFragment([
                'group_id' => null,
            ])
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP);
    }

    #[Test]
    public function test_update_with_assignement_to_zero_group_returns_success_with_updated_resource()
    {
        $this->assertDatabaseHas('twofaccount_group_assignments', [
            'twofaccount_id' => $this->twofaccountA->id,
            'user_id'        => $this->user->id,
            'group_id'       => $this->userGroupA->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => 0]
            ))
            ->assertOk()
            ->assertJsonFragment([
                'group_id' => null,
            ])
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP);
    }

    #[Test]
    public function test_update_with_assignement_to_new_groupid_returns_success_with_updated_resource()
    {
        $this->assertDatabaseHas('twofaccount_group_assignments', [
            'twofaccount_id' => $this->twofaccountA->id,
            'user_id'        => $this->user->id,
            'group_id'       => $this->userGroupA->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => $this->userGroupB->id]
            ))
            ->assertOk()
            ->assertJsonFragment([
                'group_id' => $this->userGroupB->id,
            ])
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP);
    }

    #[Test]
    public function test_update_with_assignement_to_missing_groupid_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => 9999999]
            ))
            ->assertJsonValidationErrorFor('group_id');
    }

    #[Test]
    public function test_update_with_assignement_to_missing_groupid_withdraws_the_account()
    {
        Groups::shouldReceive('assign')
            ->andThrow(ModelNotFoundException::class);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, array_merge(
                OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP,
                ['group_id' => $this->userGroupB->id]
            ))
            ->assertOk()
            ->assertJsonFragment([
                'group_id' => null,
            ]);
    }

    #[Test]
    public function test_update_twofaccount_with_invalid_data_returns_validation_error()
    {
        $twofaccount = TwoFAccount::factory()->create();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountA->id, self::ARRAY_OF_INVALID_PARAMETERS)
            ->assertStatus(422);
    }

    #[Test]
    public function test_update_twofaccount_of_another_user_is_forbidden()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountC->id, OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_HOTP)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_update_with_removed_icon_prevents_official_logo_fetching()
    {
        $attributes = ([
            'otp_type'   => 'totp',
            'account'    => OtpTestData::ACCOUNT,
            'service'    => OtpTestData::SERVICE,
            'secret'     => OtpTestData::SECRET,
            'algorithm'  => OtpTestData::ALGORITHM_DEFAULT,
            'digits'     => OtpTestData::DIGITS_DEFAULT,
            'period'     => OtpTestData::PERIOD_DEFAULT,
            'legacy_uri' => OtpTestData::TOTP_SHORT_URI,
            'icon'       => 'icon.png',
        ]);
        $twofaccount        = TwoFAccount::factory()->for($this->user)->create($attributes);
        $attributes['icon'] = '';

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $twofaccount->id, $attributes);

        $this->assertNull($response->json('icon'));
    }

    #[Test]
    public function test_transfer_ownership_returns_success_and_reassigns_account_to_new_owner()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk()
            ->assertExactJson([
                'twofaccount_id' => $this->twofaccountC->id,
                'owner_id' => $this->user->id,
            ]);

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_to_an_unverified_user_returns_validation_error()
    {
        Settings::set('enableSharing', true);
        $this->enforceEmailVerification();
        $unverifiedUser = User::factory()->unverified()->create();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $unverifiedUser->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('new_owner_id');

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->anotherUser->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_with_invalid_password_returns_unauthorized()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => strrev(self::DEFAULT_USER_PASSWORD),
            ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'unauthorized');

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->anotherUser->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_with_no_password_returns_invalid()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->anotherUser->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_from_auth_proxy_user_does_not_expect_password()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'reverse-proxy-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
            ])
            ->assertOk()
            ->assertExactJson([
                'twofaccount_id' => $this->twofaccountC->id,
                'owner_id' => $this->user->id,
            ]);

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_from_auth_proxy_user_returns_success_with_unexpected_password()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'reverse-proxy-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => strrev(self::DEFAULT_USER_PASSWORD),
            ])
            ->assertOk()
            ->assertExactJson([
                'twofaccount_id' => $this->twofaccountC->id,
                'owner_id' => $this->user->id,
            ]);

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_from_sso_user_does_not_expect_password()
    {
        Settings::set('enableSharing', true);

        $ssoUser = User::factory()->ssoUser()->create();
        $twofaccountToTransfer = TwoFAccount::factory()
            ->for($ssoUser)
            ->create();

        $this->actingAs($ssoUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $twofaccountToTransfer->id . '/owner', [
                'new_owner_id' => $this->user->id,
            ])
            ->assertOk()
            ->assertExactJson([
                'twofaccount_id' => $twofaccountToTransfer->id,
                'owner_id' => $this->user->id,
            ]);

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $twofaccountToTransfer->id,
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_from_sso_user_returns_success_with_unexpected_password()
    {
        Settings::set('enableSharing', true);

        $ssoUser = User::factory()->ssoUser()->create();
        $twofaccountToTransfer = TwoFAccount::factory()
            ->for($ssoUser)
            ->create();

        $this->actingAs($ssoUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $twofaccountToTransfer->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => strrev(self::DEFAULT_USER_PASSWORD),
            ])
            ->assertOk()
            ->assertExactJson([
                'twofaccount_id' => $twofaccountToTransfer->id,
                'owner_id' => $this->user->id,
            ]);

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $twofaccountToTransfer->id,
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_from_sso_administrator_expects_password_when_sso_is_disabled()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableSso', false);

        $ssoUser = User::factory()->ssoUser()->administrator()->create();
        $twofaccountToTransfer = TwoFAccount::factory()
            ->for($ssoUser)
            ->create();

        $this->actingAs($ssoUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $twofaccountToTransfer->id . '/owner', [
                'new_owner_id' => $this->user->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirm_password']);

        $this->actingAs($ssoUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $twofaccountToTransfer->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => strrev(self::DEFAULT_USER_PASSWORD),
            ])
            ->assertUnauthorized();
    }

    #[Test]
    public function test_transfer_ownership_of_missing_twofaccount_returns_not_found()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/1000000/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertNotFound();
    }

    #[Test]
    public function test_transfer_ownership_returns_forbidden_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertForbidden()
            ->assertJsonPath('message', __('error.sharing_is_disabled'));

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->anotherUser->id,
        ]);

        Settings::set('enableSharing', true);
    }

    #[Test]
    public function test_transfer_ownership_of_another_user_account_returns_forbidden_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->anotherUser->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertForbidden()
            ->assertJsonPath('message', __('error.sharing_is_disabled'));

        $this->assertDatabaseHas('twofaccounts', [
            'id' => $this->twofaccountC->id,
            'user_id' => $this->anotherUser->id,
        ]);

        Settings::set('enableSharing', true);
    }

    #[Test]
    public function test_transfer_ownership_removes_explicit_share_of_new_owner()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('twofaccount_shares', [
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_keeps_explicit_share_to_other_users()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->assertDatabaseHas('twofaccount_shares', [
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_does_not_reassign_created_by_user_id()
    {
        Settings::set('enableSharing', true);

        $share = TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->assertDatabaseHas('twofaccount_shares', [
            'id' => $share->id,
            'created_by_user_id' => $this->anotherUser->id,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_of_another_user_twofaccount_is_forbidden()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_transfer_ownership_to_same_owner_returns_validation_error()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->anotherUser->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('new_owner_id');
    }

    #[Test]
    public function test_transfer_ownership_to_unknown_user_returns_validation_error()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => 9999999,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('new_owner_id');
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_access_and_grants_new_owner_access()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertForbidden();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertOk();
    }

    #[Test]
    public function test_transfer_ownership_grants_new_owner_secret_access()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '?withSecret=1')
            ->assertOk()
            ->assertJsonPath('secret', $this->twofaccountC->secret);
    }

    #[Test]
    public function test_transfer_ownership_grants_new_owner_qrcode_access()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/qrcode')
            ->assertOk();
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_otp_access_without_share_all()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/otp')
            ->assertForbidden();
    }

    #[Test]
    public function test_transfer_ownership_keeps_share_all_scope_if_already_applied()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->assertDatabaseHas('twofaccount_shares', [
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
        ]);
    }

    #[Test]
    public function test_transfer_ownership_with_share_all_keeps_old_owner_view_access()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertOk();

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_transfer_ownership_with_share_all_keeps_old_owner_otp_access()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/otp')
            ->assertOk()
            ->assertJsonPath('password', fn ($value) => is_string($value) && strlen($value) > 0);

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_transfer_ownership_with_share_all_does_not_expose_secret_to_old_owner()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '?withSecret=1')
            ->assertOk()
            ->assertJsonMissingPath('secret');

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_transfer_ownership_with_share_all_forbids_old_owner_qrcode_access()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/qrcode')
            ->assertForbidden();

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_transfer_ownership_updates_count_for_old_and_new_owner()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertOk()
            ->assertExactJson([
                'owned' => 2,
                'shared' => 0,
                'total' => 2,
            ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertOk()
            ->assertExactJson([
                'owned' => 3,
                'shared' => 0,
                'total' => 3,
            ]);
    }

    #[Test]
    public function test_transfer_ownership_without_share_all_keeps_old_owner_count_as_shared()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertOk()
            ->assertExactJson([
                'owned' => 2,
                'shared' => 0,
                'total' => 2,
            ]);
    }

    #[Test]
    public function test_transfer_ownership_with_share_all_keeps_old_owner_count_as_shared()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertOk()
            ->assertExactJson([
                'owned' => 2,
                'shared' => 1,
                'total' => 3,
            ]);

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_manage_shares_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares')
            ->assertForbidden();
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_update_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PUT', '/api/v1/twofaccounts/' . $this->twofaccountC->id, OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_HOTP)
            ->assertForbidden();
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_delete_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertForbidden();
    }

    #[Test]
    public function test_transfer_ownership_grants_new_owner_manage_shares_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares')
            ->assertOk();
    }

    #[Test]
    public function test_transfer_ownership_grants_new_owner_share_store_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares', [
                'user_ids' => [$this->anotherUser->id],
            ])
            ->assertCreated()
            ->assertJsonPath('twofaccount_id', $this->twofaccountC->id)
            ->assertJsonPath('specific_users.0.id', $this->anotherUser->id);
    }

    #[Test]
    public function test_transfer_ownership_grants_new_owner_share_all_permission()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares/all')
            ->assertCreated()
            ->assertJsonPath('is_shared_with_all', true)
            ->assertJsonPath('twofaccount_id', $this->twofaccountC->id);

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_transfer_ownership_grants_new_owner_unshare_all_permission()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares')
            ->assertNoContent();
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_share_store_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares', [
                'user_ids' => [$this->anotherUser->id],
            ])
            ->assertForbidden();
    }

    #[Test]
    public function test_transfer_ownership_revokes_old_owner_share_all_permission()
    {
        Settings::set('enableSharing', true);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/owner', [
                'new_owner_id' => $this->user->id,
                'confirm_password' => self::DEFAULT_USER_PASSWORD,
            ])
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/shares/all')
            ->assertForbidden();
    }

    #[Test]
    public function test_otp_logs_returns_logs_for_given_totp_account()
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp')
            ->assertOk();

        $result = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp-logs')
            ->assertOk();

        $ip = $result->baseRequest->ip();

        $result->assertJsonCount(1)
            ->assertJsonPath('0.requester_name', $this->user->name)
            ->assertJsonPath('0.requester_email', $this->user->email)
            ->assertJsonPath('0.owner_name', $this->user->name)
            ->assertJsonPath('0.owner_email', $this->user->email)
            ->assertJsonPath('0.otp_type', $this->twofaccountA->otp_type)
            ->assertJsonPath('0.ip_address', $ip)
            ->assertJsonMissingPath('0.counter');
    }

    #[Test]
    public function test_otp_logs_returns_logs_for_given_hotp_account()
    {
        $hotpAccount = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $hotpAccount->id . '/otp')
            ->assertOk();

        $result = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $hotpAccount->id . '/otp-logs')
            ->assertOk();

        $ip = $result->baseRequest->ip();

        $result->assertJsonCount(1)
            ->assertJsonPath('0.requester_name', $this->user->name)
            ->assertJsonPath('0.requester_email', $this->user->email)
            ->assertJsonPath('0.owner_name', $this->user->name)
            ->assertJsonPath('0.owner_email', $this->user->email)
            ->assertJsonPath('0.otp_type', $hotpAccount->otp_type)
            ->assertJsonPath('0.ip_address', $ip)
            ->assertJsonPath('0.counter', $hotpAccount->counter + 1);
    }

    #[Test]
    public function test_otp_logs_returns_logs_for_given_account_including_shared_one()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->user->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp')
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp')
            ->assertOk();

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/otp')
            ->assertOk();

        $result = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp-logs')
            ->assertOk();

        $ip = $result->baseRequest->ip();

        $result->assertJsonCount(2)
            ->assertJsonPath('0.requester_name', $this->anotherUser->name)
            ->assertJsonPath('0.requester_email', $this->anotherUser->email)
            ->assertJsonPath('0.owner_name', $this->user->name)
            ->assertJsonPath('0.owner_email', $this->user->email)
            ->assertJsonPath('0.otp_type', $this->twofaccountA->otp_type)
            ->assertJsonPath('0.ip_address', $ip)
            ->assertJsonPath('1.requester_name', $this->user->name)
            ->assertJsonPath('1.requester_email', $this->user->email)
            ->assertJsonPath('1.owner_name', $this->user->name)
            ->assertJsonPath('1.owner_email', $this->user->email)
            ->assertJsonPath('1.otp_type', $this->twofaccountA->otp_type)
            ->assertJsonPath('1.ip_address', $ip);
    }

    #[Test]
    public function test_otp_logs_returns_logs_with_deleted_requester_data()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->user->id,
        ]);

        $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp')
            ->assertOk();

        $anotherUserName = $this->anotherUser->name;
        $anotherUserEmail = $this->anotherUser->email;
        $this->anotherUser->delete();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp-logs')
            ->assertOk()
            ->assertJsonPath('0.requester_name', $anotherUserName)
            ->assertJsonPath('0.requester_email', $anotherUserEmail);
    }

    #[Test]
    public function test_otp_logs_returns_logs_with_deleted_requester_and_owner_data()
    {
        Settings::set('enableSharing', true);

        $newOwner = User::factory()->create();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp')
            ->assertOk();

        TwoFAccounts::transferOwnership($this->twofaccountA, $newOwner);

        $userName = $this->user->name;
        $userEmail = $this->user->email;

        $this->user->delete();

        $this->actingAs($newOwner, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp-logs')
            ->assertOk()
            ->assertJsonPath('0.requester_name', $userName)
            ->assertJsonPath('0.requester_email', $userEmail)
            ->assertJsonPath('0.owner_name', $userName)
            ->assertJsonPath('0.owner_email', $userEmail);
    }

    #[Test]
    public function test_migrate_valid_gauth_payload_returns_success_with_consistent_resources()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'payload'    => MigrationTestData::GOOGLE_AUTH_MIGRATION_URI,
                'withSecret' => 1,
            ])
            ->assertOk()
            ->assertJsonCount(2, $key = null)
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_DEFAULT,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE . '_bis',
                'account'   => OtpTestData::ACCOUNT . '_bis',
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_DEFAULT,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ])
            ->assertJsonMissingPath('0.is_borrowed')
            ->assertJsonMissingPath('0.borrowed_by')
            ->assertJsonMissingPath('0.is_shared')
            ->assertJsonMissingPath('1.is_borrowed')
            ->assertJsonMissingPath('1.borrowed_by')
            ->assertJsonMissingPath('1.is_shared');
    }

    #[Test]
    public function test_migrate_with_invalid_gauth_payload_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'uri' => MigrationTestData::INVALID_GOOGLE_AUTH_MIGRATION_URI,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_migrate_payload_with_duplicates_returns_negative_ids()
    {
        $twofaccount = TwoFAccount::factory()->for($this->user)->create([
            'otp_type'   => 'totp',
            'account'    => OtpTestData::ACCOUNT,
            'service'    => OtpTestData::SERVICE,
            'secret'     => OtpTestData::SECRET,
            'algorithm'  => OtpTestData::ALGORITHM_DEFAULT,
            'digits'     => OtpTestData::DIGITS_DEFAULT,
            'period'     => OtpTestData::PERIOD_DEFAULT,
            'legacy_uri' => OtpTestData::TOTP_SHORT_URI,
            'icon'       => '',
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration?withSecret=1', [
                'payload' => MigrationTestData::GOOGLE_AUTH_MIGRATION_URI,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'id'        => -1,
                'service'   => OtpTestData::SERVICE,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_DEFAULT,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE . '_bis',
                'account'   => OtpTestData::ACCOUNT . '_bis',
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_DEFAULT,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ]);
    }

    #[Test]
    public function test_migrate_identifies_duplicates_in_authenticated_user_twofaccounts_only()
    {
        $this->user['preferences->getOfficialIcons'] = false;

        $twofaccount = TwoFAccount::factory()->for($this->anotherUser)->create([
            'otp_type'   => 'totp',
            'account'    => OtpTestData::ACCOUNT,
            'service'    => OtpTestData::SERVICE,
            'secret'     => OtpTestData::SECRET,
            'algorithm'  => OtpTestData::ALGORITHM_DEFAULT,
            'digits'     => OtpTestData::DIGITS_DEFAULT,
            'period'     => OtpTestData::PERIOD_DEFAULT,
            'legacy_uri' => OtpTestData::TOTP_SHORT_URI,
            'icon'       => '',
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration?withSecret=1', [
                'payload' => MigrationTestData::GOOGLE_AUTH_MIGRATION_URI,
            ])
            ->assertOk()
            ->assertJsonFragment([
                'id'        => 0,
                'account'   => OtpTestData::ACCOUNT,
                'service'   => OtpTestData::SERVICE,
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'digits'    => OtpTestData::DIGITS_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'icon'      => null,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE . '_bis',
                'account'   => OtpTestData::ACCOUNT . '_bis',
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_DEFAULT,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ]);
    }

    #[Test]
    public function test_migrate_gauth_payload_over_the_records_limit_returns_validation_error()
    {
        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'payload' => MigrationTestData::GOOGLE_AUTH_MIGRATION_URI_PREFIX
                    . base64_encode(str_repeat(MigrationTestData::GOOGLE_AUTH_EMPTY_RECORD, 150000)),
            ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_migrate_invalid_gauth_payload_returns_bad_request()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'payload' => MigrationTestData::GOOGLE_AUTH_MIGRATION_URI_WITH_INVALID_DATA,
            ])
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_migrate_valid_aegis_json_file_returns_success()
    {
        $file = LocalFile::fake()->validAegisJsonFile();

        $response = $this->withHeaders(['Content-Type' => 'multipart/form-data'])
            ->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'file'       => $file,
                'withSecret' => 1,
            ])
            ->assertOk()
            ->assertJsonCount(3, $key = null)
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_CUSTOM,
                'algorithm' => OtpTestData::ALGORITHM_CUSTOM,
                'period'    => OtpTestData::PERIOD_CUSTOM,
                'counter'   => null,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'hotp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_CUSTOM,
                'algorithm' => OtpTestData::ALGORITHM_CUSTOM,
                'period'    => null,
                'counter'   => OtpTestData::COUNTER_CUSTOM,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::STEAM,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'steamtotp',
                'secret'    => OtpTestData::STEAM_SECRET,
                'digits'    => OtpTestData::DIGITS_STEAM,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ]);
    }

    #[Test]
    #[DataProvider('invalidAegisJsonFileProvider')]
    public function test_migrate_invalid_aegis_json_file_returns_bad_request(\Illuminate\Http\Testing\File $file)
    {
        $response = $this->withHeaders(['Content-Type' => 'multipart/form-data'])
            ->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'file' => $file,
            ])
            ->assertStatus(400);
    }

    /**
     * Provide invalid Aegis JSON files for import tests
     */
    public static function invalidAegisJsonFileProvider()
    {
        return [
            'encryptedAegisJsonFile' => [
                LocalFile::fake()->encryptedAegisJsonFile(),
            ],
            'invalidAegisJsonFile' => [
                LocalFile::fake()->invalidAegisJsonFile(),
            ],
        ];
    }

    #[Test]
    #[DataProvider('validPlainTextFileProvider')]
    public function test_migrate_valid_plain_text_file_returns_success(\Illuminate\Http\Testing\File $file)
    {
        $response = $this->withHeaders(['Content-Type' => 'multipart/form-data'])
            ->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'file'       => $file,
                'withSecret' => 1,
            ])
            ->assertOk()
            ->assertJsonCount(3, $key = null)
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'totp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_CUSTOM,
                'algorithm' => OtpTestData::ALGORITHM_CUSTOM,
                'period'    => OtpTestData::PERIOD_CUSTOM,
                'counter'   => null,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::SERVICE,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'hotp',
                'secret'    => OtpTestData::SECRET,
                'digits'    => OtpTestData::DIGITS_CUSTOM,
                'algorithm' => OtpTestData::ALGORITHM_CUSTOM,
                'period'    => null,
                'counter'   => OtpTestData::COUNTER_CUSTOM,
            ])
            ->assertJsonFragment([
                'id'        => 0,
                'service'   => OtpTestData::STEAM,
                'account'   => OtpTestData::ACCOUNT,
                'otp_type'  => 'steamtotp',
                'secret'    => OtpTestData::STEAM_SECRET,
                'digits'    => OtpTestData::DIGITS_STEAM,
                'algorithm' => OtpTestData::ALGORITHM_DEFAULT,
                'period'    => OtpTestData::PERIOD_DEFAULT,
                'counter'   => null,
            ]);
    }

    /**
     * Provide valid Plain Text files for import tests
     */
    public static function validPlainTextFileProvider()
    {
        return [
            'validPlainTextFile' => [
                LocalFile::fake()->validPlainTextFile(),
            ],
            'validPlainTextFileWithNewLines' => [
                LocalFile::fake()->validPlainTextFileWithNewLines(),
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidPlainTextFileProvider')]
    public function test_migrate_invalid_plain_text_file_returns_bad_request(\Illuminate\Http\Testing\File $file)
    {
        $response = $this->withHeaders(['Content-Type' => 'multipart/form-data'])
            ->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/migration', [
                'file' => $file,
            ])
            ->assertStatus(400);
    }

    /**
     * Provide invalid Plain Text files for import tests
     */
    public static function invalidPlainTextFileProvider()
    {
        return [
            'invalidPlainTextFileEmpty' => [
                LocalFile::fake()->invalidPlainTextFileEmpty(),
            ],
            'invalidPlainTextFileNoUri' => [
                LocalFile::fake()->invalidPlainTextFileNoUri(),
            ],
            'invalidPlainTextFileWithInvalidUri' => [
                LocalFile::fake()->invalidPlainTextFileWithInvalidUri(),
            ],
            'invalidPlainTextFileWithInvalidLine' => [
                LocalFile::fake()->invalidPlainTextFileWithInvalidLine(),
            ],
        ];
    }

    #[Test]
    public function test_reorder_returns_success()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/reorder', [
                'orderedIds' => [$this->twofaccountB->id, $this->twofaccountA->id],
            ])
            ->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'orderedIds',
            ])
            ->assertJsonFragment([
                'orderedIds' => [
                    $this->twofaccountB->id,
                    $this->twofaccountA->id,
                ],
            ]);
    }

    #[Test]
    public function test_reorder_shared_twofaccounts_is_allowed()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/reorder', [
                'orderedIds' => [$this->twofaccountC->id, $this->twofaccountB->id, $this->twofaccountA->id],
            ])
            ->assertOk()
            ->assertJsonFragment([
                'orderedIds' => [
                    $this->twofaccountC->id,
                    $this->twofaccountB->id,
                    $this->twofaccountA->id,
                ],
            ]);
    }

    #[Test]
    public function test_index_returns_twofaccounts_sorted_with_custom_user_order()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/reorder', [
                'orderedIds' => [$this->twofaccountC->id, $this->twofaccountB->id, $this->twofaccountA->id],
            ])
            ->assertOk();

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonPath('0.id', $this->twofaccountC->id)
            ->assertJsonPath('1.id', $this->twofaccountB->id)
            ->assertJsonPath('2.id', $this->twofaccountA->id);
    }

    #[Test]
    public function test_reorder_with_invalid_data_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/reorder', [
                'orderedIds' => '3,2,1',
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_reorder_twofaccounts_of_another_user_is_forbidden()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/reorder', [
                'orderedIds' => [$this->twofaccountB->id, $this->twofaccountD->id],
            ])
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_unshare_removes_borrower_custom_order_entry()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/reorder', [
                'orderedIds' => [$this->twofaccountC->id, $this->twofaccountB->id, $this->twofaccountA->id],
            ])
            ->assertOk();

        $this->assertDatabaseHas('twofaccount_user_orders', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountC->id,
        ]);

        resolve(TwoFAccountShareService::class)->revokeUserShare($this->twofaccountC, $this->user);

        $this->assertDatabaseMissing('twofaccount_user_orders', [
            'user_id'        => $this->user->id,
            'twofaccount_id' => $this->twofaccountC->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts')
            ->assertOk()
            ->assertJsonMissing([
                'id' => $this->twofaccountC->id,
            ]);
    }

    #[Test]
    public function test_preview_returns_success_with_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/preview', [
                'uri' => OtpTestData::TOTP_FULL_CUSTOM_URI,
            ])
            ->assertOk()
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_CUSTOM_TOTP)
            ->assertJsonMissingPath('is_borrowed')
            ->assertJsonMissingPath('borrowed_by')
            ->assertJsonMissingPath('is_shared')
            ->assertJsonMissingPath('is_shared_with_all');
    }
    
    #[Test]
    public function test_preview_rejects_oversized_uri_quickly()
    {
        $uri = 'otpauth://totp/Probe:worker?secret=JBSWY3DPEHPK3PXP&issuer=Probe&period='
            . str_repeat('0', 200000) . 'x';

        $start = microtime(true);

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/preview', ['uri' => $uri])
            ->assertStatus(422)
            ->assertJsonValidationErrors('uri');

        $this->assertLessThan(1.0, microtime(true) - $start);
    }

    #[Test]
    public function test_preview_with_invalid_data_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/preview', [
                'uri' => OtpTestData::INVALID_OTPAUTH_URI,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_export_returns_json_migration_resource()
    {
        $this->twofaccountA = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP);
        $this->twofaccountB = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountA->id . ',' . $this->twofaccountB->id)
            ->assertOk()
            ->assertJsonStructure(self::VALID_EXPORT_STRUTURE)
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP)
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP);
    }

    #[Test]
    public function test_export_returns_plain_text_with_otpauth_uris()
    {
        $this->twofaccountA = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP);
        $this->twofaccountB = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountA->id . ',' . $this->twofaccountB->id . '&otpauth=1')
            ->assertOk()
            ->assertJsonStructure(self::VALID_EXPORT_AS_URIS_STRUTURE)
            ->assertJsonFragment(['uri' => $this->twofaccountA->getURI()])
            ->assertJsonFragment(['uri' => $this->twofaccountB->getURI()]);
    }

    #[Test]
    public function test_export_returns_plain_text_with_otpauth_uris_preserving_special_characters()
    {
        $serviceWithAmpersand = TwoFAccount::factory()->for($this->user)->create(array_merge(
            self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP,
            [
                'service' => 'AT&T',
                'account' => OtpTestData::ACCOUNT,
            ]
        ));
        $accountWithPlus = TwoFAccount::factory()->for($this->user)->create(array_merge(
            self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP,
            [
                'service' => 'service',
                'account' => 'user+tag@example.com',
            ]
        ));
        $accountWithQuestionMark = TwoFAccount::factory()->for($this->user)->create(array_merge(
            self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP,
            [
                'service' => 'service',
                'account' => 'user?x@example.com',
            ]
        ));

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $serviceWithAmpersand->id . ',' . $accountWithPlus->id . ',' . $accountWithQuestionMark->id . '&otpauth=1')
            ->assertOk()
            ->assertJsonStructure(self::VALID_EXPORT_AS_URIS_STRUTURE)
            ->assertJsonFragment(['uri' => $serviceWithAmpersand->getURI()])
            ->assertJsonFragment(['uri' => $accountWithPlus->getURI()])
            ->assertJsonFragment(['uri' => $accountWithQuestionMark->getURI()]);

        $reimported = collect($response->json('data'))
            ->map(fn ($item) => (new TwoFAccount)->fillWithURI($item['uri'], false, true))
            ->map(fn (TwoFAccount $twofaccount) => [$twofaccount->service, $twofaccount->account])
            ->all();

        $this->assertContains(['AT&T', OtpTestData::ACCOUNT], $reimported);
        $this->assertContains(['service', 'user+tag@example.com'], $reimported);
        $this->assertContains(['service', 'user?x@example.com'], $reimported);
    }

    #[Test]
    public function test_export_returns_json_migration_resource_when_otpauth_param_is_off()
    {
        $this->twofaccountA = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP);
        $this->twofaccountB = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountA->id . ',' . $this->twofaccountB->id . '&otpauth=0')
            ->assertOk()
            ->assertJsonStructure(self::VALID_EXPORT_STRUTURE)
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP)
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP);
    }

    #[Test]
    public function test_export_too_many_ids_returns_bad_request()
    {
        TwoFAccount::factory()->count(102)->for($this->user)->create();

        $ids = DB::table('twofaccounts')->where('user_id', $this->user->id)->pluck('id')->implode(',');

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $ids)
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
                'reason',
            ]);
    }

    #[Test]
    public function test_export_missing_twofaccount_returns_existing_ones_only()
    {
        $this->twofaccountA = TwoFAccount::factory()->for($this->user)->create(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountA->id . ',1000')
            ->assertJsonFragment(self::JSON_FRAGMENTS_FOR_DEFAULT_TOTP);
    }

    #[Test]
    public function test_export_twofaccount_of_another_user_is_forbidden()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountC->id)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_export_of_shared_twofaccount_is_forbidden()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountA->id,
            'shared_with_user_id' => $this->anotherUser->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->anotherUser, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountA->id . ',' . $this->twofaccountC->id)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_export_returns_nulled_icon_resource_when_icon_file_is_missing()
    {
        $this->twofaccountA = TwoFAccount::factory()->for($this->user)->create(array_merge(
            self::JSON_FRAGMENTS_FOR_DEFAULT_HOTP,
            [
                'icon' => 'icon_without_file_on_disk.png',
            ]
        ));

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/export?ids=' . $this->twofaccountA->id)
            ->assertJsonFragment([
                'icon'      => 'icon_without_file_on_disk.png',
                'icon_file' => null,
                'icon_mime' => null,
            ]);
    }

    #[Test]
    public function test_get_otp_using_totp_twofaccount_id_returns_consistent_resource()
    {
        $twofaccount = TwoFAccount::factory()->for($this->user)->create([
            'otp_type'   => 'totp',
            'account'    => OtpTestData::ACCOUNT,
            'service'    => OtpTestData::SERVICE,
            'secret'     => OtpTestData::SECRET,
            'algorithm'  => OtpTestData::ALGORITHM_DEFAULT,
            'digits'     => OtpTestData::DIGITS_DEFAULT,
            'period'     => OtpTestData::PERIOD_DEFAULT,
            'legacy_uri' => OtpTestData::TOTP_SHORT_URI,
            'icon'       => '',
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $twofaccount->id . '/otp')
            ->assertOk()
            ->assertJsonStructure(self::VALID_OTP_RESOURCE_STRUCTURE_FOR_TOTP)
            ->assertJsonFragment([
                'otp_type' => 'totp',
                'period'   => OtpTestData::PERIOD_DEFAULT,
            ]);
    }

    #[Test]
    public function test_get_otp_by_posting_totp_uri_returns_consistent_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', [
                'uri' => OtpTestData::TOTP_FULL_CUSTOM_URI,
            ])
            ->assertOk()
            ->assertJsonStructure(self::VALID_OTP_RESOURCE_STRUCTURE_FOR_TOTP)
            ->assertJsonFragment([
                'otp_type' => 'totp',
                'period'   => OtpTestData::PERIOD_CUSTOM,
            ]);
    }

    #[Test]
    public function test_get_otp_by_posting_totp_parameters_returns_consistent_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_TOTP)
            ->assertOk()
            ->assertJsonStructure(self::VALID_OTP_RESOURCE_STRUCTURE_FOR_TOTP)
            ->assertJsonFragment([
                'otp_type' => 'totp',
                'period'   => OtpTestData::PERIOD_CUSTOM,
            ]);
    }

    #[Test]
    public function test_get_otp_using_hotp_twofaccount_id_returns_consistent_resource()
    {
        $twofaccount = TwoFAccount::factory()->for($this->user)->create([
            'otp_type'   => 'hotp',
            'account'    => OtpTestData::ACCOUNT,
            'service'    => OtpTestData::SERVICE,
            'secret'     => OtpTestData::SECRET,
            'algorithm'  => OtpTestData::ALGORITHM_DEFAULT,
            'digits'     => OtpTestData::DIGITS_DEFAULT,
            'period'     => null,
            'legacy_uri' => OtpTestData::HOTP_SHORT_URI,
            'icon'       => '',
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $twofaccount->id . '/otp')
            ->assertOk()
            ->assertJsonStructure(self::VALID_OTP_RESOURCE_STRUCTURE_FOR_HOTP)
            ->assertJsonFragment([
                'otp_type' => 'hotp',
                'counter'  => OtpTestData::COUNTER_DEFAULT + 1,
            ]);
    }

    #[Test]
    public function test_get_otp_by_posting_hotp_uri_returns_consistent_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', [
                'uri' => OtpTestData::HOTP_FULL_CUSTOM_URI,
            ])
            ->assertOk()
            ->assertJsonStructure(self::VALID_OTP_RESOURCE_STRUCTURE_FOR_HOTP)
            ->assertJsonFragment([
                'otp_type' => 'hotp',
                'counter'  => OtpTestData::COUNTER_CUSTOM + 1,
            ]);
    }

    #[Test]
    public function test_get_otp_by_posting_hotp_parameters_returns_consistent_resource()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', OtpTestData::ARRAY_OF_FULL_VALID_PARAMETERS_FOR_CUSTOM_HOTP)
            ->assertOk()
            ->assertJsonStructure(self::VALID_OTP_RESOURCE_STRUCTURE_FOR_HOTP)
            ->assertJsonFragment([
                'otp_type' => 'hotp',
                'counter'  => OtpTestData::COUNTER_CUSTOM + 1,
            ]);
    }

    #[Test]
    public function test_get_otp_by_posting_multiple_inputs_returns_bad_request()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', [
                'uri' => OtpTestData::HOTP_FULL_CUSTOM_URI,
                'key' => 'value',
            ])
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
                'reason',
            ]);
    }

    #[Test]
    public function test_get_otp_dispatched_otp_generated_event()
    {
        Event::fake();
        
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountA->id . '/otp')
            ->assertOk();

        Event::assertDispatched(OtpGenerated::class);
    }

    #[Test]
    public function test_get_otp_using_indecipherable_twofaccount_id_returns_bad_request()
    {
        Settings::set('useEncryption', true);

        $twofaccount = TwoFAccount::factory()->for($this->user)->create();

        DB::table('twofaccounts')
            ->where('id', $twofaccount->id)
            ->update([
                'secret' => '**encrypted**',
            ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $twofaccount->id . '/otp')
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_get_otp_using_missing_twofaccount_id_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/1000/otp')
            ->assertNotFound();
    }

    #[Test]
    public function test_get_otp_by_posting_invalid_uri_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', [
                'uri' => OtpTestData::INVALID_OTPAUTH_URI,
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function test_get_otp_by_posting_invalid_parameters_returns_validation_error()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/twofaccounts/otp', self::ARRAY_OF_INVALID_PARAMETERS)
            ->assertStatus(422);
    }

    #[Test]
    public function test_get_otp_of_another_user_twofaccount_is_forbidden()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/otp')
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_get_otp_of_shared_twofaccount_returns_success()
    {
        Event::fake();
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/otp')
            ->assertOk()
            ->assertJsonPath('password', fn ($value) => is_string($value) && strlen($value) > 0);

        Event::assertDispatched(OtpGenerated::class);
    }

    #[Test]
    public function test_get_otp_of_shared_twofaccount_fails_when_sharing_feature_is_disabled()
    {
        Settings::set('enableSharing', false);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/' . $this->twofaccountC->id . '/otp')
            ->assertForbidden()
            ->assertJsonPath('message', __('error.sharing_is_disabled'));
    }

    #[Test]
    public function test_count_returns_right_number_of_twofaccounts()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertStatus(200)
            ->assertExactJson([
                'owned' => 2,
                'shared' => 0,
                'total' => 2,
            ]);
    }

    #[Test]
    public function test_count_includes_shared_twofaccounts()
    {
        Settings::set('enableSharing', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertStatus(200)
            ->assertExactJson([
                'owned' => 2,
                'shared' => 1,
                'total' => 3,
            ]);
    }

    #[Test]
    public function test_count_includes_accounts_shared_with_all_users()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', true);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertStatus(200)
            ->assertExactJson([
                'owned' => 2,
                'shared' => 1,
                'total' => 3,
            ]);

        Settings::set('enableAllUsersSharingScope', false);
    }

    #[Test]
    public function test_count_excludes_accounts_shared_with_all_users_when_all_users_scope_is_disabled()
    {
        Settings::set('enableSharing', true);
        Settings::set('enableAllUsersSharingScope', false);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => null,
            'scope' => TwoFAccountShare::SCOPE_ALL_USERS,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertStatus(200)
            ->assertExactJson([
                'owned' => 2,
                'shared' => 0,
                'total' => 2,
            ]);

        Settings::set('enableAllUsersSharingScope', true);
    }

    #[Test]
    public function test_count_excludes_shared_twofaccounts_when_sharing_is_disabled()
    {
        Settings::set('enableSharing', false);

        TwoFAccountShare::create([
            'twofaccount_id' => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope' => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id' => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('GET', '/api/v1/twofaccounts/count')
            ->assertStatus(200)
            ->assertExactJson([
                'owned' => 2,
                'shared' => 0,
                'total' => 2,
            ]);
            
        Settings::set('enableSharing', true);
    }

    #[Test]
    public function test_withdraw_returns_success()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/withdraw?ids=1,2')
            ->assertOk()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_withdraw_shared_account_removes_only_requester_assignment()
    {
        Settings::set('enableSharing', true);
        
        TwoFAccountShare::create([
            'twofaccount_id'      => $this->twofaccountC->id,
            'shared_with_user_id' => $this->user->id,
            'scope'               => TwoFAccountShare::SCOPE_USER,
            'created_by_user_id'  => $this->anotherUser->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('POST', '/api/v1/groups/' . $this->userGroupA->id . '/assign', [
                'ids' => [$this->twofaccountC->id],
            ])
            ->assertOk();

        $this->assertDatabaseHas('twofaccount_group_assignments', [
            'twofaccount_id' => $this->twofaccountC->id,
            'user_id'        => $this->user->id,
            'group_id'       => $this->userGroupA->id,
        ]);

        $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/withdraw?ids=' . $this->twofaccountC->id)
            ->assertOk();

        $this->assertDatabaseMissing('twofaccount_group_assignments', [
            'twofaccount_id' => $this->twofaccountC->id,
            'user_id'        => $this->user->id,
        ]);

        $this->assertDatabaseHas('twofaccount_group_assignments', [
            'twofaccount_id' => $this->twofaccountC->id,
            'user_id'        => $this->anotherUser->id,
            'group_id'       => $this->anotherUserGroupA->id,
        ]);
    }

    #[Test]
    public function test_withdraw_too_many_ids_returns_bad_request()
    {
        TwoFAccount::factory()->count(102)->for($this->user)->create();

        $ids = DB::table('twofaccounts')->where('user_id', $this->user->id)->pluck('id')->implode(',');

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('PATCH', '/api/v1/twofaccounts/withdraw?ids=' . $ids)
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
                'reason',
            ]);
    }

    #[Test]
    public function test_destroy_twofaccount_returns_success()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/' . $this->twofaccountA->id)
            ->assertNoContent();
    }

    #[Test]
    public function test_destroy_missing_twofaccount_returns_not_found()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/1000')
            ->assertNotFound();
    }

    #[Test]
    public function test_destroy_twofaccount_of_another_user_is_forbidden()
    {
        $response = $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts/' . $this->twofaccountC->id)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }

    #[Test]
    public function test_batch_destroy_twofaccount_returns_success()
    {
        TwoFAccount::factory()->count(3)->for($this->user)->create();

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts?ids=' . $this->twofaccountA->id . ',' . $this->twofaccountB->id)
            ->assertNoContent();
    }

    #[Test]
    public function test_batch_destroy_too_many_twofaccounts_returns_bad_request()
    {
        TwoFAccount::factory()->count(102)->for($this->user)->create();

        $ids = DB::table('twofaccounts')->where('user_id', $this->user->id)->pluck('id')->implode(',');

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts?ids=' . $ids)
            ->assertStatus(400)
            ->assertJsonStructure([
                'message',
                'reason',
            ]);
    }

    #[Test]
    public function test_batch_destroy_twofaccount_of_another_user_is_forbidden()
    {
        TwoFAccount::factory()->count(2)->for($this->anotherUser)->create();

        $ids = DB::table('twofaccounts')
            ->where('user_id', $this->anotherUser->id)
            ->pluck('id')
            ->implode(',');

        $response = $this->actingAs($this->user, 'api-guard')
            ->json('DELETE', '/api/v1/twofaccounts?ids=' . $ids)
            ->assertForbidden()
            ->assertJsonStructure([
                'message',
            ]);
    }
}
