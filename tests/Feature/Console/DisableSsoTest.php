<?php

namespace Tests\Feature\Console;

use App\Console\Commands\DisableSso;
use App\Facades\Settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(DisableSso::class)]
class DisableSsoTest extends FeatureTestCase
{
    #[Test]
    public function test_command_disables_sso_and_sso_only()
    {
        Settings::set('enableSso', true);
        Settings::set('useSsoOnly', true);

        $this->artisan('2fauth:disable-sso')->assertSuccessful();

        $this->assertFalse((bool) Settings::get('enableSso'));
        $this->assertFalse((bool) Settings::get('useSsoOnly'));
    }
}
