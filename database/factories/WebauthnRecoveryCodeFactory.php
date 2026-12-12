<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WebauthnRecoveryCode;
use App\Services\WebauthnRecoveryCodeService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebauthnRecoveryCode>
 */
class WebauthnRecoveryCodeFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<WebauthnRecoveryCode>
     */
    protected $model = WebauthnRecoveryCode::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition() : array
    {
        return [
            'user_id'   => User::factory(),
            'code_hash' => WebauthnRecoveryCodeService::hash(fake()->unique()->bothify('????-????-????-????')),
            'used_at'   => null,
        ];
    }

    /**
     * Indicate that the code has already been used.
     */
    public function used() : static
    {
        return $this->state(fn () => ['used_at' => now()]);
    }
}
