<?php

namespace Tests\Feature;

use App\Events\ScanForNewReleaseCalled;
use App\Facades\Settings;
use App\Http\Controllers\SinglePageController;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\HttpRequestTestData;
use Tests\FeatureTestCase;

#[CoversClass(SinglePageController::class)]
class ViewTest extends FeatureTestCase
{
    protected function setUp() : void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            config('2fauth.latestReleaseUrl') => Http::response(HttpRequestTestData::LATEST_RELEASE_BODY_NO_NEW_RELEASE),
        ]);
    }

    #[Test]
    public function test_landing_view_is_returned()
    {
        $response = $this->get('/');

        $response->assertSuccessful()
            ->assertViewIs('landing');
    }

    #[Test]
    public function test_landing_view_has_data()
    {
        $response = $this->get('/');

        $response->assertViewHas('appSettings');
        $response->assertViewHas('appConfig');
        $response->assertViewHas('urls');
        $response->assertViewHas('defaultPreferences');
        $response->assertViewHas('lockedPreferences');
        $response->assertViewHas('subdirectory');
        $response->assertViewHas('isDemoApp');
        $response->assertViewHas('isTestingApp');
        $response->assertViewHas('lang');
        $response->assertViewHas('locales');
        $response->assertViewHas('cspNonce');
    }

    #[Test]
    public function test_landing_view_tells_the_front_end_whether_email_verification_is_enforced()
    {
        $this->get('/')->assertViewHas('appConfig', fn (string $appConfig) => json_decode($appConfig, true)['emailVerificationEnforced'] === false);

        $this->enforceEmailVerification();

        $this->get('/')->assertViewHas('appConfig', fn (string $appConfig) => json_decode($appConfig, true)['emailVerificationEnforced'] === true);
    }

    #[Test]
    public function test_calling_index_fires_ScanForNewReleaseCalled_event()
    {
        Event::fake();

        $this->get('/');

        Event::assertDispatched(ScanForNewReleaseCalled::class);
    }

    #[Test]
    public function test_calling_index_does_not_fire_ScanForNewReleaseCalled_event()
    {
        Event::fake();
        Settings::set('checkForUpdate', false);

        $this->get('/');

        Event::assertNotDispatched(ScanForNewReleaseCalled::class);
    }
}
