<?php

namespace Tests\Feature\Http\Auth;

use App\Extensions\WebauthnCredentialBroker;
use App\Http\Controllers\Auth\WebAuthnRecoveryCancelController;
use App\Http\Controllers\Auth\WebAuthnRecoveryRequestController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * WebAuthnRecoveryRequestControllerTest test class
 */
#[CoversClass(WebAuthnRecoveryRequestController::class)]
#[CoversClass(WebAuthnRecoveryCancelController::class)]
#[CoversClass(WebauthnCredentialBroker::class)]
class WebAuthnRecoveryRequestControllerTest extends FeatureTestCase
{
    protected User $user;

    const TOKEN = 'a-valid-recovery-token';

    protected function setUp() : void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    protected function requestRecovery() : void
    {
        DB::table(config('auth.passwords.webauthn.table'))->insert([
            'email'      => $this->user->email,
            'token'      => Hash::make(self::TOKEN),
            'created_at' => now()->toDateTimeString(),
        ]);
    }

    #[Test]
    public function test_destroy_cancels_the_pending_recovery()
    {
        $this->requestRecovery();

        $this->actingAs($this->user, 'web-guard')
            ->json('DELETE', '/webauthn/recovery-request')
            ->assertNoContent();

        $this->assertDatabaseMissing(config('auth.passwords.webauthn.table'), ['email' => $this->user->email]);
    }

    #[Test]
    public function test_cancel_with_the_emailed_link_cancels_the_recovery()
    {
        $this->requestRecovery();

        $this->json('POST', '/webauthn/recover/cancel', ['email' => $this->user->email, 'token' => self::TOKEN])
            ->assertOk();

        $this->assertDatabaseMissing(config('auth.passwords.webauthn.table'), ['email' => $this->user->email]);
    }

    #[Test]
    public function test_cancel_with_a_wrong_token_changes_nothing_and_answers_the_same()
    {
        $this->requestRecovery();

        $valid = $this->json('POST', '/webauthn/recover/cancel', ['email' => 'unknown@example.org', 'token' => self::TOKEN]);
        $wrong = $this->json('POST', '/webauthn/recover/cancel', ['email' => $this->user->email, 'token' => 'wrong-token']);

        $this->assertSame($valid->getContent(), $wrong->getContent());
        $this->assertDatabaseHas(config('auth.passwords.webauthn.table'), ['email' => $this->user->email]);
    }
}
