<?php

namespace Tests\Unit\Rules;

use App\Rules\IsWithinHasherLimit;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * IsWithinHasherLimitTest test class
 */
#[CoversClass(IsWithinHasherLimit::class)]
class IsWithinHasherLimitTest extends TestCase
{
    private const BCRYPT_LIMIT = 72;

    #[Test]
    public function test_bcrypt_accepts_password_up_to_the_limit() : void
    {
        config(['hashing.driver' => 'bcrypt', 'hashing.bcrypt.limit' => self::BCRYPT_LIMIT]);

        $validator = Validator::make(
            ['value' => str_repeat('A', self::BCRYPT_LIMIT)],
            ['value' => [new IsWithinHasherLimit]]
        );

        $this->assertFalse($validator->fails());
    }

    #[Test]
    public function test_bcrypt_rejects_password_longer_than_the_limit() : void
    {
        config(['hashing.driver' => 'bcrypt', 'hashing.bcrypt.limit' => self::BCRYPT_LIMIT]);

        $validator = Validator::make(
            ['value' => str_repeat('A', self::BCRYPT_LIMIT + 1)],
            ['value' => [new IsWithinHasherLimit]]
        );

        $this->assertTrue($validator->fails());
    }

    #[Test]
    public function test_bcrypt_limit_is_counted_in_bytes() : void
    {
        config(['hashing.driver' => 'bcrypt', 'hashing.bcrypt.limit' => self::BCRYPT_LIMIT]);

        $validator = Validator::make(
            ['value' => str_repeat('é', self::BCRYPT_LIMIT / 2 + 1)],
            ['value' => [new IsWithinHasherLimit]]
        );

        $this->assertTrue($validator->fails());
    }

    #[Test]
    public function test_rule_is_ignored_when_bcrypt_limit_is_disabled() : void
    {
        config(['hashing.driver' => 'bcrypt', 'hashing.bcrypt.limit' => null]);

        $validator = Validator::make(
            ['value' => str_repeat('A', self::BCRYPT_LIMIT * 2)],
            ['value' => [new IsWithinHasherLimit]]
        );

        $this->assertFalse($validator->fails());
    }

    #[Test]
    public function test_rule_is_ignored_with_another_hash_driver() : void
    {
        config(['hashing.driver' => 'argon2id', 'hashing.bcrypt.limit' => self::BCRYPT_LIMIT]);

        $validator = Validator::make(
            ['value' => str_repeat('A', self::BCRYPT_LIMIT * 2)],
            ['value' => [new IsWithinHasherLimit]]
        );

        $this->assertFalse($validator->fails());
    }
}
