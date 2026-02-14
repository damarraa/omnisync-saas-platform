<?php

namespace App\Models;

use App\Enums\MediaType;
use App\Enums\PostStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class ScheduledPost extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'instagram_account_id',
        'media_type',
        'media_path',
        'caption',
        'scheduled_at',
        'published_at',
        'instagram_media_id',
        'status',
        'retry_count',
        'error_log',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
        'media_type' => MediaType::class,
        'status' => PostStatus::class,
        'retry_count' => 'integer',
    ];

    /**
     * Get the user that owns the scheduled post.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the Instagram account associated with this post.
     */
    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }

    /**
     * Check if the post is due for publishing.
     */
    public function isDue(): bool
    {
        return $this->status === PostStatus::SCHEDULED
            && $this->scheduled_at !== null
            && $this->scheduled_at->isPast();
    }

    /**
     * Check if the post can be edited.
     */
    public function canBeEdited(): bool
    {
        return in_array($this->status, [PostStatus::DRAFT, PostStatus::SCHEDULED]);
    }

    /**
     * Check if the post can be deleted.
     */
    public function canBeDeleted(): bool
    {
        return true;
    }

    /**
     * Mark the post as published.
     */
    public function markAsPublished(string $mediaId): void
    {
        $this->update([
            'status' => PostStatus::PUBLISHED,
            'instagram_media_id' => $mediaId,
            'published_at' => now(),
        ]);
    }

    /**
     * Mark the post as failed.
     */
    public function markAsFailed(string $error): void
    {
        $this->update([
            'status' => PostStatus::FAILED,
            'error_log' => $error,
        ]);
    }

    /**
     * Increment the retry count.
     */
    public function incrementRetry(): void
    {
        $this->increment('retry_count');
    }

    /**
     * Scope a query to only include posts due for publishing.
     */
    public function scopeDueForPublishing(Builder $query): Builder
    {
        return $query->where('status', PostStatus::SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now());
    }

    /**
     * Scope a query to only include posts for a specific user.
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
