<?php

namespace Tests\Api\v1\Requests;

use App\Api\v1\Requests\TwoFAccountUpdateRequest;
use App\Models\TwoFAccount;
use App\Rules\IsBase32Encoded;
use App\Rules\IsWithinSecretMaxLength;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * TwoFAccountUpdateRequestTest test class
 */
#[CoversClass(TwoFAccountUpdateRequest::class)]
#[CoversClass(IsBase32Encoded::class)]
#[CoversClass(IsWithinSecretMaxLength::class)]
class TwoFAccountUpdateRequestTest extends TestCase
{
    use WithoutMiddleware;

    #[Test]
    public function test_user_is_authorized()
    {
        Auth::shouldReceive('check')
            ->once()
            ->andReturn(true);

        $request = new TwoFAccountUpdateRequest;

        $this->assertTrue($request->authorize());
    }

    #[Test]
    #[DataProvider('provideValidData')]
    public function test_valid_data(array $data) : void
    {
        $request = new TwoFAccountUpdateRequest;
        $request->merge($data);

        $validator = Validator::make($data, $request->rules());

        $this->assertFalse($validator->fails());
    }

    /**
     * Provide Valid data for validation test
     */
    public static function provideValidData() : array
    {
        return [
            [[
                'service'   => null,
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => str_repeat('A', TwoFAccount::SECRET_MAX_LENGTH),
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => 30,
                'counter'   => null,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => 'icon.png',
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => 30,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => 'icon.png',
                'otp_type'  => 'hotp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 8,
                'algorithm' => 'sha1',
                'counter'   => 10,
            ]],
            [[
                'service'   => null,
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'hotp',
                'secret'    => 'eeee',
                'digits'    => 10,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
        ];
    }

    #[Test]
    #[DataProvider('provideInvalidData')]
    public function test_invalid_data(array $data) : void
    {
        $request = new TwoFAccountUpdateRequest;
        $request->merge($data);

        $validator = Validator::make($data, $request->rules());

        $this->assertTrue($validator->fails());
    }

    /**
     * Provide invalid data for validation test
     */
    public static function provideInvalidData() : array
    {
        return [
            [[
                'service'   => null,
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => str_repeat('A', TwoFAccount::SECRET_MAX_LENGTH + 8),
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => 30,
                'counter'   => null,
            ]],
            [[
                'service'   => null,
                'account'   => 'My:Account',
                'icon'      => null,
                'otp_type'  => 'hotp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'My:Service',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'hotp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => null,
                'account'   => 'My:Account',
                'icon'      => null,
                'otp_type'  => 'Xotp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => null,
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'hotp',
                'secret'    => 1000,
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 4,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 11,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'Xsha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => 0,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 4,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => -1,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => null,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => null,
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => null,
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => '../../../../../local.sqlite',
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
            [[
                'service'   => 'MyService',
                'account'   => 'MyAccount',
                'icon'      => 'sub/icon.png',
                'otp_type'  => 'totp',
                'secret'    => 'A4GRFHZVRBGY7UIW',
                'digits'    => 6,
                'algorithm' => 'sha1',
                'period'    => null,
                'counter'   => 15,
            ]],
        ];
    }
}
