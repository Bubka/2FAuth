<?php

namespace Tests\Feature\Http\Auth;

use App\Facades\Settings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

class RaceConditionTest extends FeatureTestCase
{
    private int $providerCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        
        DB::table('users')->delete();
        Settings::set('enableSso', true);
        Settings::set('disableRegistration', false);
    }

    /**
     * Create a mock Socialite user with the given ID and email.
     */
    private function providerUser(string $id, string $email): SocialiteUser
    {
        $user = new SocialiteUser;
        $user->id = $id;
        $user->email = $email;
        $user->name = $id;
        $user->nickname = $id;
        return $user;
    }

    #[Test]
    public function test_interleaved_callbacks_cannot_promote_two_first_users(): void
    {
        $providerUsers = [
            $this->providerUser('bootstrap-owner', 'bootstrap-owner@provider.test'),
            $this->providerUser('racing-attacker', 'racing-attacker@provider.test'),
        ];

        Socialite::shouldReceive('driver->user')->twice()->andReturnUsing(function () use (&$providerUsers) {
            return $providerUsers[$this->providerCalls++];
        });

        $nestedResponse = null;
        $interleavingTriggered = false;

        User::saving(function (User $user) use (&$nestedResponse, &$interleavingTriggered) {
            if ($user->oauth_id !== 'bootstrap-owner' || $interleavingTriggered) {
                return;
            }

            $interleavingTriggered = true;
            $nestedResponse = $this->get('/socialite/callback/github');
        });

        $firstResponse = $this->get('/socialite/callback/github');
        $admins        = User::admins()->pluck('oauth_id')->all();

        $this->assertSame(2, $this->providerCalls);
        $this->assertTrue($interleavingTriggered);
        $this->assertNotNull($nestedResponse);
        $this->assertSame(302, $nestedResponse->getStatusCode());
        $this->assertSame(302, $firstResponse->getStatusCode());
        $this->assertCount(1, $admins);
    }

    #[Test]
    public function test_sequential_callbacks_only_make_the_first_user_admin(): void
    {
        $providerUsers = [
            $this->providerUser('bootstrap-owner', 'bootstrap-owner@provider.test'),
            $this->providerUser('later-user', 'later-user@provider.test'),
        ];

        Socialite::shouldReceive('driver->user')->twice()->andReturnUsing(function () use (&$providerUsers) {
            return $providerUsers[$this->providerCalls++];
        });

        $firstResponse = $this->get('/socialite/callback/github');
        $secondResponse = $this->get('/socialite/callback/github');
        $admins = User::admins()->pluck('oauth_id')->all();

        $this->assertSame(2, $this->providerCalls);
        $this->assertSame(302, $firstResponse->getStatusCode());
        $this->assertSame(302, $secondResponse->getStatusCode());
        $this->assertSame(['bootstrap-owner'], $admins);
    }
}