<?php

namespace Tests\Feature\Http\Auth;

use App\Facades\Settings;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Data\PasswordTestData;
use Tests\FeatureTestCase;

/**
 * Tests the enforceStrongPasswords setting against the password-setting endpoints
 */
class StrongPasswordsTest extends FeatureTestCase
{
    private User $user;

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    private function register(string $password)
    {
        DB::table('users')->delete();

        return $this->json('POST', '/user', [
            'name'                  => PasswordTestData::USERNAME,
            'email'                 => PasswordTestData::EMAIL,
            'password'              => $password,
            'password_confirmation' => $password,
        ]);
    }

    private function changePassword(string $password)
    {
        return $this->actingAs($this->user, 'web-guard')
            ->json('PATCH', '/user/password', [
                'currentPassword'       => UserFactory::USER_PASSWORD,
                'password'              => $password,
                'password_confirmation' => $password,
            ]);
    }

    #[Test]
    public function test_setting_is_disabled_by_default_and_shared_with_visitors()
    {
        $this->assertFalse(Settings::get('enforceStrongPasswords'));
        $this->assertArrayHasKey('enforceStrongPasswords', Settings::forVisitor());
    }

    #[Test]
    public function test_weak_password_is_accepted_when_setting_is_disabled()
    {
        $this->register(PasswordTestData::WEAK_PASSWORD)->assertCreated();
    }

    #[Test]
    public function test_weak_password_is_rejected_on_registration_when_setting_is_enabled()
    {
        Settings::set('enforceStrongPasswords', true);

        $this->register(PasswordTestData::WEAK_PASSWORD)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    #[Test]
    public function test_strong_password_is_accepted_on_registration_when_setting_is_enabled()
    {
        Settings::set('enforceStrongPasswords', true);

        $this->register(PasswordTestData::STRONG_PASSWORD)->assertCreated();
    }

    #[Test]
    public function test_weak_password_is_rejected_on_password_change_when_setting_is_enabled()
    {
        Settings::set('enforceStrongPasswords', true);

        $this->changePassword(PasswordTestData::WEAK_PASSWORD)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->changePassword(PasswordTestData::STRONG_PASSWORD)->assertOk();
    }

    #[Test]
    public function test_hasher_limit_is_still_enforced_when_setting_is_disabled()
    {
        config(['hashing.driver' => 'bcrypt']);

        $this->register(PasswordTestData::TOO_LONG_PASSWORD)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    #[Test]
    public function test_existing_weak_password_still_works_when_setting_is_enabled()
    {
        Settings::set('enforceStrongPasswords', true);

        $this->json('POST', '/user/login', [
            'email'    => $this->user->email,
            'password' => UserFactory::USER_PASSWORD,
        ])
            ->assertOk()
            ->assertJsonFragment(['message' => 'authenticated']);
    }
}
