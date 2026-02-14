<?php

namespace Database\Factories;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InstagramAccount>
 */
class InstagramAccountFactory extends Factory
{
    protected $model = InstagramAccount::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'instagram_business_id' => fake()->unique()->numerify('##########'),
            'username' => fake()->userName(),
            'name' => fake()->name(),
            'access_token' => fake()->sha256(),
            'token_expires_at' => now()->addDays(60),
            'page_id' => fake()->numerify('##########'),
            'page_name' => fake()->company(),
        ];
    }

    /**
     * Indicate that the token is expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'token_expires_at' => now()->subDay(),
        ]);
    }

    /**
     * Indicate that the token is expiring soon.
     */
    public function expiringSoon(int $days = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'token_expires_at' => now()->addDays($days),
        ]);
    }
}
