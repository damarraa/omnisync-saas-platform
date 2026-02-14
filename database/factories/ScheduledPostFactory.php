<?php

namespace Database\Factories;

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Models\InstagramAccount;
use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ScheduledPost>
 */
class ScheduledPostFactory extends Factory
{
    protected $model = ScheduledPost::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'instagram_account_id' => InstagramAccount::factory(),
            'media_type' => fake()->randomElement(MediaType::cases()),
            'media_path' => 'posts/' . fake()->date('Y/m/d') . '/' . fake()->uuid() . '.jpg',
            'caption' => fake()->optional()->text(200),
            'scheduled_at' => null,
            'published_at' => null,
            'instagram_media_id' => null,
            'status' => PostStatus::DRAFT,
            'retry_count' => 0,
            'error_log' => null,
        ];
    }

    /**
     * Indicate that the post is scheduled.
     */
    public function scheduled(\DateTimeInterface $scheduledAt = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => $scheduledAt ?? now()->addHour(),
        ]);
    }

    /**
     * Indicate that the post is published.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PostStatus::PUBLISHED,
            'published_at' => now(),
            'instagram_media_id' => fake()->numerify('##########'),
        ]);
    }

    /**
     * Indicate that the post has failed.
     */
    public function failed(string $error = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PostStatus::FAILED,
            'error_log' => $error ?? 'Test error message',
            'retry_count' => 3,
        ]);
    }

    /**
     * Indicate that the post is due for publishing.
     */
    public function due(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => now()->subMinute(),
        ]);
    }
}
