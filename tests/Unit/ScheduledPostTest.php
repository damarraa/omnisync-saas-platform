<?php

namespace Tests\Unit;

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Models\InstagramAccount;
use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_due_returns_true_for_scheduled_past_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => now()->subMinute(),
        ]);

        $this->assertTrue($post->isDue());
    }

    public function test_is_due_returns_false_for_future_scheduled_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => now()->addHour(),
        ]);

        $this->assertFalse($post->isDue());
    }

    public function test_is_due_returns_false_for_draft_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::DRAFT,
            'scheduled_at' => now()->subMinute(),
        ]);

        $this->assertFalse($post->isDue());
    }

    public function test_can_be_edited_returns_true_for_draft_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::DRAFT,
        ]);

        $this->assertTrue($post->canBeEdited());
    }

    public function test_can_be_edited_returns_true_for_scheduled_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
        ]);

        $this->assertTrue($post->canBeEdited());
    }

    public function test_can_be_edited_returns_false_for_published_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::PUBLISHED,
        ]);

        $this->assertFalse($post->canBeEdited());
    }

    public function test_can_be_edited_returns_false_for_failed_posts(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::FAILED,
        ]);

        $this->assertFalse($post->canBeEdited());
    }

    public function test_can_be_deleted_returns_true_for_all_statuses(): void
    {
        foreach (PostStatus::cases() as $status) {
            $post = ScheduledPost::factory()->create([
                'status' => $status,
            ]);

            $this->assertTrue($post->canBeDeleted());
        }
    }

    public function test_mark_as_published_updates_status_and_metadata(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
        ]);

        $mediaId = 'instagram_media_123';
        $post->markAsPublished($mediaId);

        $this->assertEquals(PostStatus::PUBLISHED, $post->fresh()->status);
        $this->assertEquals($mediaId, $post->fresh()->instagram_media_id);
        $this->assertNotNull($post->fresh()->published_at);
    }

    public function test_mark_as_failed_updates_status_and_error_log(): void
    {
        $post = ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
        ]);

        $error = 'Test error message';
        $post->markAsFailed($error);

        $this->assertEquals(PostStatus::FAILED, $post->fresh()->status);
        $this->assertEquals($error, $post->fresh()->error_log);
    }

    public function test_increment_retry_increases_retry_count(): void
    {
        $post = ScheduledPost::factory()->create([
            'retry_count' => 0,
        ]);

        $post->incrementRetry();
        $this->assertEquals(1, $post->fresh()->retry_count);

        $post->incrementRetry();
        $this->assertEquals(2, $post->fresh()->retry_count);
    }

    public function test_scope_due_for_publishing_returns_only_due_posts(): void
    {
        // Create posts with different statuses and times
        ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => now()->subMinute(),
        ]);

        ScheduledPost::factory()->create([
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => now()->addHour(),
        ]);

        ScheduledPost::factory()->create([
            'status' => PostStatus::DRAFT,
            'scheduled_at' => now()->subMinute(),
        ]);

        ScheduledPost::factory()->create([
            'status' => PostStatus::PUBLISHED,
            'scheduled_at' => now()->subMinute(),
        ]);

        $duePosts = ScheduledPost::dueForPublishing()->get();

        $this->assertCount(1, $duePosts);
        $this->assertEquals(PostStatus::SCHEDULED, $duePosts->first()->status);
        $this->assertTrue($duePosts->first()->scheduled_at->isPast());
    }

    public function test_scope_for_user_returns_only_user_posts(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        ScheduledPost::factory()->count(3)->create(['user_id' => $user1->id]);
        ScheduledPost::factory()->count(2)->create(['user_id' => $user2->id]);

        $user1Posts = ScheduledPost::forUser($user1->id)->get();
        $user2Posts = ScheduledPost::forUser($user2->id)->get();

        $this->assertCount(3, $user1Posts);
        $this->assertCount(2, $user2Posts);
    }

    public function test_belongs_to_user_relationship(): void
    {
        $user = User::factory()->create();
        $post = ScheduledPost::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $post->user);
        $this->assertEquals($user->id, $post->user->id);
    }

    public function test_belongs_to_instagram_account_relationship(): void
    {
        $account = InstagramAccount::factory()->create();
        $post = ScheduledPost::factory()->create(['instagram_account_id' => $account->id]);

        $this->assertInstanceOf(InstagramAccount::class, $post->instagramAccount);
        $this->assertEquals($account->id, $post->instagramAccount->id);
    }
}
