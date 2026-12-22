<?php

namespace Tests\Feature\Services;

use App\Facades\Icons;
use App\Facades\LogoLib;
use App\Models\User;
use App\Services\IconService;
use App\Services\LogoLib\TfaLogoLib;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\CommonDataProvider;
use Tests\Data\HttpRequestTestData;
use Tests\Data\OtpTestData;
use Tests\FeatureTestCase;

/**
 * IconServiceTest test class
 */
#[CoversClass(IconService::class)]
#[CoversClass(Icons::class)]
class IconServiceTest extends FeatureTestCase
{
    use WithoutMiddleware;

    protected IconService $iconService;

    protected function setUp() : void
    {
        parent::setUp();

        Storage::fake('icons');
        Storage::fake('iconPacks');
        Storage::fake('logos');

        Http::preventStrayRequests();
        Http::fake([
            CommonDataProvider::TFA_URL            => Http::response(HttpRequestTestData::SVG_LOGO_BODY, 200),
            CommonDataProvider::SELFH_URL          => Http::response(HttpRequestTestData::SVG_LOGO_BODY, 200),
            CommonDataProvider::DASHBOARDICONS_URL => Http::response(HttpRequestTestData::SVG_LOGO_BODY, 200),
            TfaLogoLib::TFA_JSON_URL               => Http::response(HttpRequestTestData::TFA_JSON_BODY, 200),
        ]);
    }

    #[Test]
    public function test_build_from_official_logo_calls_logo_lib_to_get_the_icon()
    {
        LogoLib::shouldReceive('driver->getIcon')
            ->once()
            ->with('fakeService')
            ->andReturn('value');

        $this->iconService = $this->app->make(IconService::class);
        $this->iconService->buildFromOfficialLogo('fakeService');
    }

    #[Test]
    public function test_build_from_official_logo_uses_the_preferred_icon_pack()
    {
        $user                            = User::factory()->create();
        $user['preferences->iconSource'] = 'iconpack';
        $user['preferences->iconPack']   = 'myIconPack';
        $user->save();

        Storage::disk('iconPacks')->put('myIconPack/' . OtpTestData::ICON_SVG, HttpRequestTestData::SVG_LOGO_BODY_VARIANT_DARK);

        $this->iconService = $this->app->make(IconService::class);
        $icon              = $this->actingAs($user)->iconService->buildFromOfficialLogo(OtpTestData::ICON_NAME);

        $this->assertNotNull($icon);
        $this->assertStringContainsString(HttpRequestTestData::SVG_LOGO_BODY_VARIANT_DARK, Storage::disk('icons')->get($icon));
        Http::assertNothingSent();
    }

    #[Test]
    public function test_build_from_official_logo_does_not_query_online_collections_when_the_icon_pack_has_no_match()
    {
        $user                            = User::factory()->create();
        $user['preferences->iconSource'] = 'iconpack';
        $user['preferences->iconPack']   = 'myIconPack';
        $user->save();

        Storage::disk('iconPacks')->put('myIconPack/another-service.svg', HttpRequestTestData::SVG_LOGO_BODY_VARIANT_DARK);

        $this->iconService = $this->app->make(IconService::class);
        $icon              = $this->actingAs($user)->iconService->buildFromOfficialLogo(OtpTestData::ICON_NAME);

        $this->assertNull($icon);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_build_from_official_logo_returns_null_when_the_preferred_icon_pack_path_is_invalid()
    {
        $user                            = User::factory()->create();
        $user['preferences->iconSource'] = 'iconpack';
        $user['preferences->iconPack']   = '../icons';
        $user->save();

        $this->iconService = $this->app->make(IconService::class);
        $icon              = $this->actingAs($user)->iconService->buildFromOfficialLogo(OtpTestData::ICON_NAME);

        $this->assertNull($icon);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_build_from_official_logo_ignores_a_preferred_icon_pack_that_is_not_a_string()
    {
        $user                            = User::factory()->create();
        $user['preferences->iconSource'] = 'iconpack';
        $user['preferences->iconPack']   = ['myIconPack'];
        $user->save();

        LogoLib::shouldReceive('driver->getIcon')
            ->once()
            ->with(OtpTestData::ICON_NAME)
            ->andReturn('value');

        $this->iconService = $this->app->make(IconService::class);

        $this->assertEquals('value', $this->actingAs($user)->iconService->buildFromOfficialLogo(OtpTestData::ICON_NAME));
    }

    #[Test]
    public function test_build_from_resource_stores_icon_and_returns_name()
    {
        $resource  = base64_decode(OtpTestData::ICON_PNG_DATA);
        $extension = 'png';

        $this->iconService = $this->app->make(IconService::class);
        $iconName          = $this->iconService->buildFromResource($resource, $extension);

        Storage::disk('icons')->assertExists($iconName);
        $this->assertEquals($resource, Storage::disk('icons')->get($iconName));
    }

    #[Test]
    public function test_build_from_resource_returns_null_when_store_fails()
    {
        Storage::shouldReceive('disk->mimeType')
            ->andReturn('image/png');

        Storage::shouldReceive('disk->put')
            ->andReturn(false);

        $this->iconService = $this->app->make(IconService::class);
        $iconName          = $this->iconService->buildFromResource('lorem', 'ipsum');

        $this->assertNull($iconName);
    }

    #[Test]
    #[DataProvider('badBuildFromResourceInputsProvider')]
    public function test_build_from_resource_with_bad_inputs_returns_null(mixed $resource, mixed $extension)
    {
        $this->iconService = $this->app->make(IconService::class);
        $iconName          = $this->iconService->buildFromResource($resource, $extension);

        $this->assertNull($iconName);
    }

    /**
     * Provide bad inputs for buildFromResource test
     */
    public static function badBuildFromResourceInputsProvider()
    {
        return [
            'NULL_RESOURCE' => [
                null,
                'png',
            ],
            'EMPTY_RESOURCE' => [
                '',
                'png',
            ],
            'BAD_RESOURCE_TYPE' => [
                false,
                'png',
            ],
            'NULL_EXTENSION' => [
                base64_decode(OtpTestData::ICON_PNG_DATA),
                null,
            ],
            'EMPTY_EXTENSION' => [
                base64_decode(OtpTestData::ICON_PNG_DATA),
                '',
            ],
            'BAD_EXTENSION_TYPE' => [
                base64_decode(OtpTestData::ICON_PNG_DATA),
                false,
            ],
            'UNSUPPORTED_EXTENSION' => [
                base64_decode(OtpTestData::ICON_GIF_DATA),
                'gif',
            ],
            'UNCONSISTENT_EXTENSION' => [
                base64_decode(OtpTestData::ICON_PNG_DATA),
                'jpeg',
            ],
        ];
    }

    #[Test]
    public function test_get_icon_packs_returns_icon_folders_which_contains_supported_icon_format()
    {
        Storage::disk('iconPacks')->put('packDirWithSvg/' . OtpTestData::ICON_SVG, OtpTestData::ICON_SVG_DATA);
        Storage::disk('iconPacks')->put('packDirWithPng/' . OtpTestData::ICON_PNG, base64_decode(OtpTestData::ICON_PNG_DATA));
        Storage::disk('iconPacks')->put('packDirWithJpeg/' . OtpTestData::ICON_JPEG, base64_decode(OtpTestData::ICON_JPEG_DATA));
        Storage::disk('iconPacks')->put('packDirWithWebp/' . OtpTestData::ICON_WEBP, base64_decode(OtpTestData::ICON_WEBP_DATA));
        Storage::disk('iconPacks')->put('packDirWithBmp/' . OtpTestData::ICON_BMP, base64_decode(OtpTestData::ICON_BMP_DATA));

        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertTrue($iconPacks->contains('name', 'packDirWithSvg'));
        $this->assertTrue($iconPacks->contains('name', 'packDirWithPng'));
        $this->assertTrue($iconPacks->contains('name', 'packDirWithJpeg'));
        $this->assertTrue($iconPacks->contains('name', 'packDirWithWebp'));
        $this->assertTrue($iconPacks->contains('name', 'packDirWithBmp'));
        $this->assertEquals(5, $iconPacks->count());
    }

    #[Test]
    public function test_get_icon_packs_returns_iconpack_in_subfolder()
    {
        Storage::disk('iconPacks')->put('packDir/variantDark/' . OtpTestData::ICON_SVG, OtpTestData::ICON_SVG_DATA);
        Storage::disk('iconPacks')->put('packDir/variantLight/' . OtpTestData::ICON_SVG, OtpTestData::ICON_SVG_DATA);

        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertTrue($iconPacks->contains('name', 'packDir/variantDark'));
        $this->assertTrue($iconPacks->contains('name', 'packDir/variantLight'));
    }

    #[Test]
    public function test_get_icon_packs_returns_empty_collection_when_no_iconpack_folder_exists()
    {
        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertEquals(0, $iconPacks->count());
    }

    #[Test]
    public function test_get_icon_packs_returns_empty_collection_when_iconpack_starts_with_dot()
    {
        Storage::disk('iconPacks')->put('.packDirWithSvg/' . OtpTestData::ICON_SVG, OtpTestData::ICON_SVG_DATA);

        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertEquals(0, $iconPacks->count());
    }

    #[Test]
    public function test_get_icon_packs_returns_empty_collection_when_no_supported_icon_format_is_found()
    {
        Storage::disk('iconPacks')->makeDirectory('emptyPackDir');
        Storage::disk('iconPacks')->put('packDirWithUnsupportedFile/test.txt', 'just some text content');

        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertEquals(0, $iconPacks->count());
    }

    #[Test]
    public function test_get_icon_packs_returns_empty_collection_when_iconpack_contains_faked_mimetype()
    {
        Storage::disk('iconPacks')->put('packDirWithPng/' . OtpTestData::ICON_PNG, base64_decode(OtpTestData::ICON_GIF_DATA));

        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertEquals(0, $iconPacks->count());
    }

    #[Test]
    public function test_get_icon_packs_returns_empty_collection_when_iconpack_contains_faked_image()
    {
        Storage::disk('iconPacks')->put('packDirWithPng/' . OtpTestData::ICON_PNG, 'fakeFileContentThatIsNotAnImage');

        $this->iconService = $this->app->make(IconService::class);
        $iconPacks         = $this->iconService->getIconPacks();

        $this->assertEquals(0, $iconPacks->count());
    }
}
