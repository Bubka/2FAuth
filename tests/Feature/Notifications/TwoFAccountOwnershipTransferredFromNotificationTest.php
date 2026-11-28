<?php

namespace Tests\Feature\Notifications;

use App\Models\TwoFAccount;
use App\Models\User;
use App\Notifications\TwoFAccountOwnershipTransferredFromNotification;
use Illuminate\Notifications\Messages\MailMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

#[CoversClass(TwoFAccountOwnershipTransferredFromNotification::class)]
class TwoFAccountOwnershipTransferredFromNotificationTest extends FeatureTestCase
{
    #[Test]
    public function test_it_renders_to_email() : void
    {
        $previousOwner = User::factory()->create();
        $newOwner      = User::factory()->create();
        $twofaccount   = TwoFAccount::factory()->for($previousOwner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $notification = new TwoFAccountOwnershipTransferredFromNotification($twofaccount, $newOwner);

        $this->assertInstanceOf(MailMessage::class, $notification->toMail($newOwner));
    }

    #[Test]
    public function test_rendered_email_contains_expected_data() : void
    {
        $previousOwner = User::factory()->create(['name' => 'Alice']);
        $newOwner      = User::factory()->create(['name' => 'Bob']);
        $twofaccount   = TwoFAccount::factory()->for($previousOwner)->create([
            'service' => 'Github',
            'account' => 'alice@example.org',
        ]);

        $notification = new TwoFAccountOwnershipTransferredFromNotification($twofaccount, $newOwner);
        $mail         = $notification->toMail($newOwner)->render();

        $this->assertStringContainsString('Bob', $mail);
        $this->assertStringContainsString('Github (alice@example.org)', $mail);
        $this->assertStringContainsString(__('link.go_to_2fauth_host'), $mail);
    }

    #[Test]
    public function test_action_link_ignores_forged_host_header() : void
    {
        $previousOwner = User::factory()->create();
        $newOwner      = User::factory()->create();
        $twofaccount   = TwoFAccount::factory()->for($previousOwner)->create();

        $this->app['request']->headers->set('Host', 'attacker.example');

        $mail = (new TwoFAccountOwnershipTransferredFromNotification($twofaccount, $newOwner))->toMail($newOwner)->render();

        $this->assertStringNotContainsString('attacker.example', $mail);
        $this->assertStringContainsString('href="' . config('app.url') . '/"', $mail);
    }
}
