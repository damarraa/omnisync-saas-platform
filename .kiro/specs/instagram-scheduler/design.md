# Design Document: Instagram Scheduler

## Overview

The Instagram Scheduler is a Laravel 12 application that enables administrators to manage multiple Instagram Business Accounts and schedule content for automatic publication. The system implements a clean architecture with service layer pattern, handling the complete OAuth flow, token management, media storage, and automated publishing via Laravel's queue and scheduler systems.

### Key Design Principles

1. **Clean Architecture**: Separation of concerns with controllers, services, jobs, and models
2. **Service Layer Pattern**: Business logic encapsulated in dedicated service classes
3. **Queue-Based Processing**: Asynchronous publishing to maintain application responsiveness
4. **Idempotent Operations**: Publishing operations can be safely retried
5. **Token Lifecycle Management**: Automatic validation and expiration tracking
6. **Fail-Safe Design**: Comprehensive error handling with retry mechanisms

### Technology Stack

- **Framework**: Laravel 12, PHP 8.3+
- **Database**: MySQL with InnoDB engine
- **Queue Driver**: Database
- **Storage**: Public disk with symbolic linking
- **HTTP Client**: Laravel HTTP Facade
- **Scheduler**: Laravel Task Scheduling (Cron)
- **API**: Instagram Graph API v19.0

## Architecture

### System Components

```
┌─────────────────────────────────────────────────────────────┐
│                        Web Layer                             │
│  ┌──────────────────┐  ┌──────────────────┐                │
│  │ OAuth Controller │  │  Post Controller │                │
│  └────────┬─────────┘  └────────┬─────────┘                │
└───────────┼────────────────────┼──────────────────────────┘
            │                    │
┌───────────┼────────────────────┼──────────────────────────┐
│           │   Service Layer    │                           │
│  ┌────────▼─────────┐  ┌───────▼──────────┐               │
│  │ Instagram Service│  │  Storage Service │               │
│  └────────┬─────────┘  └──────────────────┘               │
└───────────┼──────────────────────────────────────────────┘
            │
┌───────────┼──────────────────────────────────────────────┐
│           │   Queue Layer                                 │
│  ┌────────▼─────────┐  ┌──────────────────┐              │
│  │ PublishPostJob   │  │ Scheduler Command│              │
│  └──────────────────┘  └──────────────────┘              │
└──────────────────────────────────────────────────────────┘
            │
┌───────────┼──────────────────────────────────────────────┐
│           │   Data Layer                                  │
│  ┌────────▼─────────┐  ┌──────────────────┐              │
│  │ InstagramAccount │  │  ScheduledPost   │              │
│  │      Model       │  │      Model       │              │
│  └──────────────────┘  └──────────────────┘              │
└──────────────────────────────────────────────────────────┘
```

### Request Flow

**OAuth Connection Flow:**
```
Admin → InstagramConnectController → InstagramService
  → Meta OAuth → Exchange Tokens → Fetch Pages
  → Store Account → Redirect to Dashboard
```

**Post Scheduling Flow:**
```
Admin → PostController → Validate → Store Media
  → Create ScheduledPost → Return Success
```

**Publishing Flow:**
```
Scheduler Command (Every Minute) → Query Due Posts
  → Dispatch PublishPostJob → Create Media Container
  → Publish to Instagram → Update Status → Clean Up
```

## Components and Interfaces

### 1. InstagramConnectController

Handles OAuth flow for connecting Instagram Business Accounts.

**Responsibilities:**
- Redirect to Meta OAuth with required scopes
- Handle OAuth callback with authorization code
- Coordinate token exchange via InstagramService
- Store connected account information

**Key Methods:**
```php
public function redirect(): RedirectResponse
public function callback(Request $request): RedirectResponse
public function disconnect(InstagramAccount $account): RedirectResponse
```

### 2. PostController

Manages CRUD operations for scheduled posts.

**Responsibilities:**
- Display post listing and creation forms
- Validate and store uploaded media
- Create and update scheduled posts
- Handle post deletion with cleanup

**Key Methods:**
```php
public function index(): View
public function create(): View
public function store(StorePostRequest $request): RedirectResponse
public function edit(ScheduledPost $post): View
public function update(UpdatePostRequest $request, ScheduledPost $post): RedirectResponse
public function destroy(ScheduledPost $post): RedirectResponse
```

### 3. InstagramService

Core service for Instagram API interactions.

**Responsibilities:**
- Exchange authorization codes for tokens
- Exchange short-lived tokens for long-lived tokens
- Fetch user's Facebook Pages and Instagram accounts
- Create media containers on Instagram
- Publish media containers
- Validate token expiration

**Key Methods:**
```php
public function exchangeCodeForToken(string $code): array
public function exchangeForLongLivedToken(string $shortLivedToken): array
public function fetchUserPages(string $accessToken): array
public function findInstagramAccount(array $pages, string $accessToken): ?array
public function createMediaContainer(string $igUserId, string $accessToken, string $mediaUrl, string $caption, string $mediaType): string
public function publishMediaContainer(string $igUserId, string $accessToken, string $creationId): string
public function isTokenExpired(Carbon $expiresAt): bool
public function isTokenExpiringSoon(Carbon $expiresAt, int $days = 7): bool
```

**Instagram API Integration:**
```php
// Token Exchange
POST https://graph.facebook.com/v19.0/oauth/access_token
  ?grant_type=fb_exchange_token
  &client_id={app-id}
  &client_secret={app-secret}
  &fb_exchange_token={short-lived-token}

// Fetch Pages
GET https://graph.facebook.com/v19.0/me/accounts
  ?access_token={long-lived-token}
  &fields=id,name,instagram_business_account

// Create Media Container
POST https://graph.facebook.com/v19.0/{ig-user-id}/media
  ?image_url={public-url}
  &caption={caption}
  &access_token={access-token}

// Publish Container
POST https://graph.facebook.com/v19.0/{ig-user-id}/media_publish
  ?creation_id={container-id}
  &access_token={access-token}
```

### 4. StorageService

Handles media file storage and cleanup.

**Responsibilities:**
- Store uploaded media with unique filenames
- Generate public URLs for media access
- Delete media files after publication
- Organize files by date

**Key Methods:**
```php
public function storeMedia(UploadedFile $file, string $type): string
public function getPublicUrl(string $path): string
public function deleteMedia(string $path): bool
public function generateDatePath(): string
```

### 5. PublishPostJob

Queue job for publishing scheduled posts to Instagram.

**Responsibilities:**
- Validate token expiration
- Create media container via InstagramService
- Handle video processing delays (60 seconds)
- Publish media container
- Update post status and metadata
- Implement retry logic with exponential backoff
- Clean up media files after success

**Key Properties:**
```php
public int $tries = 3;
public array $backoff = [60, 300, 600]; // 1min, 5min, 10min
public string $queue = 'instagram-publishing';
```

**Key Methods:**
```php
public function handle(InstagramService $instagram, StorageService $storage): void
public function failed(Throwable $exception): void
```

### 6. PublishScheduledPostsCommand

Scheduled command that runs every minute to dispatch publishing jobs.

**Responsibilities:**
- Query posts due for publication
- Dispatch PublishPostJob for each due post
- Prevent overlapping executions
- Log dispatched post count

**Key Methods:**
```php
public function handle(): int
```

**Schedule Registration:**
```php
$schedule->command('instagram:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping();
```

## Data Models

### InstagramAccount Model

**Table:** `instagram_accounts`

**Schema:**
```php
Schema::create('instagram_accounts', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->onDelete('cascade');
    $table->string('instagram_business_id')->unique();
    $table->string('username');
    $table->string('name');
    $table->text('access_token');
    $table->timestamp('token_expires_at');
    $table->string('page_id');
    $table->string('page_name');
    $table->timestamps();
    
    $table->index(['user_id', 'instagram_business_id']);
});
```

**Relationships:**
- `belongsTo(User::class)`
- `hasMany(ScheduledPost::class)`

**Key Methods:**
```php
public function isTokenExpired(): bool
public function isTokenExpiringSoon(int $days = 7): bool
public function scopeForUser(Builder $query, int $userId): Builder
```

### ScheduledPost Model

**Table:** `scheduled_posts`

**Schema:**
```php
Schema::create('scheduled_posts', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->onDelete('cascade');
    $table->foreignId('instagram_account_id')->constrained()->onDelete('cascade');
    $table->enum('media_type', ['IMAGE', 'VIDEO', 'REEL']);
    $table->string('media_path');
    $table->text('caption')->nullable();
    $table->timestamp('scheduled_at')->nullable();
    $table->timestamp('published_at')->nullable();
    $table->string('instagram_media_id')->nullable();
    $table->enum('status', ['DRAFT', 'SCHEDULED', 'PUBLISHED', 'FAILED'])->default('DRAFT');
    $table->integer('retry_count')->default(0);
    $table->text('error_log')->nullable();
    $table->timestamps();
    
    $table->index(['status', 'scheduled_at']);
    $table->index(['user_id', 'status']);
});
```

**Relationships:**
- `belongsTo(User::class)`
- `belongsTo(InstagramAccount::class)`

**Key Methods:**
```php
public function isDue(): bool
public function canBeEdited(): bool
public function canBeDeleted(): bool
public function markAsPublished(string $mediaId): void
public function markAsFailed(string $error): void
public function incrementRetry(): void
public function scopeDueForPublishing(Builder $query): Builder
public function scopeForUser(Builder $query, int $userId): Builder
```

**Enums:**
```php
enum MediaType: string {
    case IMAGE = 'IMAGE';
    case VIDEO = 'VIDEO';
    case REEL = 'REEL';
}

enum PostStatus: string {
    case DRAFT = 'DRAFT';
    case SCHEDULED = 'SCHEDULED';
    case PUBLISHED = 'PUBLISHED';
    case FAILED = 'FAILED';
}
```


## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system—essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### OAuth and Token Management Properties

**Property 1: OAuth redirect contains required scopes**
*For any* OAuth redirect request, the redirect URL should contain all four required scopes: instagram_basic, instagram_content_publish, pages_show_list, and pages_read_engagement
**Validates: Requirements 1.1**

**Property 2: Token exchange chain produces long-lived token**
*For any* valid authorization code, the complete exchange chain (code → short-lived token → long-lived token) should result in a long-lived access token with 60-day expiration
**Validates: Requirements 1.2, 1.3, 2.1**

**Property 3: Page filtering identifies Instagram Business Accounts**
*For any* set of Facebook Pages, the system should correctly identify and return only pages that have an instagram_business_account field
**Validates: Requirements 1.5**

**Property 4: Account data persistence is complete**
*For any* identified Instagram Business Account, all required fields (instagram_business_id, username, name, access_token, token_expires_at, page_id, page_name, user_id) should be stored in the database
**Validates: Requirements 1.7, 1.8**

**Property 5: Instagram Business Account uniqueness**
*For any* instagram_business_id, attempting to store it twice should either fail or update the existing record, never creating duplicates
**Validates: Requirements 2.4, 2.5**

**Property 6: Token expiration validation**
*For any* publishing operation, if the associated access token has expired or will expire within 7 days, the operation should be blocked and a notification should be triggered
**Validates: Requirements 2.2, 2.3**

### Media Upload and Validation Properties

**Property 7: Media type validation**
*For any* uploaded media, the system should accept only IMAGE, VIDEO, or REEL types and reject all others
**Validates: Requirements 3.1**

**Property 8: Image format validation**
*For any* uploaded image, the system should accept only JPEG or PNG formats and reject all others
**Validates: Requirements 3.2**

**Property 9: Video validation**
*For any* uploaded video, the system should accept only MP4 format with duration between 3 seconds and 60 minutes, rejecting all others
**Validates: Requirements 3.3**

**Property 10: Media storage with unique filenames**
*For any* uploaded media file, the system should store it in the public storage disk with a unique filename and save the path in the media_path field
**Validates: Requirements 3.4, 3.5**

**Property 11: Caption length validation**
*For any* provided caption, the system should accept captions up to 2200 characters and reject longer ones
**Validates: Requirements 3.6**

**Property 12: Media ownership association**
*For any* uploaded media, the system should associate it with both the authenticated user (user_id) and the selected Instagram account (instagram_account_id)
**Validates: Requirements 3.7, 3.8**

### Post Scheduling Properties

**Property 13: Future scheduling validation**
*For any* schedule time, the system should accept only timestamps in the future and reject past timestamps
**Validates: Requirements 4.1**

**Property 14: Status assignment based on scheduling**
*For any* post, if a schedule time is provided, the status should be SCHEDULED; if no schedule time is provided, the status should be DRAFT
**Validates: Requirements 4.2, 4.3**

**Property 15: Scheduled post initialization**
*For any* newly created scheduled post, retry_count should be initialized to 0 and published_at should be NULL
**Validates: Requirements 4.5**

### Automated Publishing Properties

**Property 16: Due post selection**
*For any* set of posts, the scheduler should select only posts where status equals SCHEDULED and scheduled_at is less than or equal to the current time
**Validates: Requirements 5.1**

**Property 17: Job dispatching for due posts**
*For any* set of due posts identified by the scheduler, a Publisher job should be dispatched for each post
**Validates: Requirements 5.2**

**Property 18: Token validation before publishing**
*For any* Publisher job execution, the system should validate that the associated access token has not expired before attempting to publish
**Validates: Requirements 5.3**

**Property 19: Media container creation with correct parameters**
*For any* post being published, the system should create a Media_Container by calling the Instagram Graph API with the correct endpoint (/{ig-user-id}/media), media URL (image_url or video_url based on type), and caption
**Validates: Requirements 5.4, 5.5**

**Property 20: Video processing delay**
*For any* video Media_Container creation, the system should wait at least 60 seconds before attempting to publish the container
**Validates: Requirements 5.7**

**Property 21: Successful publication updates**
*For any* successfully published post, the system should update status to PUBLISHED, store the instagram_media_id, set published_at to the current timestamp, and delete the local media file
**Validates: Requirements 5.8, 5.9**

### Error Handling and Retry Properties

**Property 22: Retry tracking on failure**
*For any* failed publishing attempt, the system should increment retry_count and store the error message in error_log
**Validates: Requirements 6.1, 6.2**

**Property 23: Exponential backoff retry logic**
*For any* failed publishing job where retry_count is less than 3, the system should re-queue the job with exponential backoff delays (1 minute for first retry, 5 minutes for second, 10 minutes for third)
**Validates: Requirements 6.3, 10.3**

**Property 24: Retry limit enforcement**
*For any* publishing job that fails 3 times, the system should set status to FAILED, stop retrying, and notify the admin
**Validates: Requirements 6.4, 6.5, 10.4**

**Property 25: Expired token error handling**
*For any* publishing attempt with an expired access token, the system should set status to FAILED and include a token expiration message in error_log
**Validates: Requirements 6.6**

### Account Management Properties

**Property 26: Account filtering by user**
*For any* user viewing their connected accounts, the system should display only Instagram accounts associated with their user_id
**Validates: Requirements 7.1**

**Property 27: Account display completeness**
*For any* displayed connected account, the system should show username, name, page_name, and token expiration status
**Validates: Requirements 7.2**

**Property 28: Account disconnection cascade**
*For any* disconnected Instagram account, the system should delete the account record and set all associated scheduled posts to FAILED status
**Validates: Requirements 7.3, 7.4**

**Property 29: Multiple account support**
*For any* user, the system should allow connecting multiple Instagram Business Accounts
**Validates: Requirements 7.5**

### Post Management Properties

**Property 30: Post filtering by user**
*For any* user viewing their scheduled posts, the system should display only posts associated with their user_id
**Validates: Requirements 8.1**

**Property 31: Post display completeness**
*For any* displayed post, the system should show media preview, caption, scheduled_at, status, and associated Instagram account
**Validates: Requirements 8.2**

**Property 32: Edit permissions based on status**
*For any* post, if status is DRAFT or SCHEDULED, modifications should be allowed; if status is PUBLISHED or FAILED, modifications should be prevented
**Validates: Requirements 8.3, 8.4**

**Property 33: Deletion behavior based on status**
*For any* post deletion, if status is DRAFT or SCHEDULED, both the database record and media file should be deleted; if status is PUBLISHED, only the database record should be deleted
**Validates: Requirements 8.5, 8.6**

### Queue and Scheduler Properties

**Property 34: Queue assignment**
*For any* dispatched Publisher job, the system should assign it to the instagram-publishing queue
**Validates: Requirements 10.2**

**Property 35: Scheduler logging**
*For any* scheduler command execution, the system should log the number of posts dispatched for publishing
**Validates: Requirements 9.3**

**Property 36: Error resilience in scheduler**
*For any* error encountered during scheduler command execution, the system should log the error and continue processing remaining posts
**Validates: Requirements 9.5**

### Media Storage Properties

**Property 37: Public storage location**
*For any* uploaded media file, the system should store it in the public storage disk
**Validates: Requirements 11.1**

**Property 38: Public URL generation**
*For any* media file used in Media_Container creation, the system should provide a full public URL that is accessible via HTTP
**Validates: Requirements 11.3**

**Property 39: Date-based file organization**
*For any* uploaded media file, the system should organize it in subdirectories based on the upload date
**Validates: Requirements 11.4**

### API Rate Limiting Properties

**Property 40: Rate limit error handling**
*For any* Instagram API request that returns HTTP 429, the system should implement retry logic and wait for the duration specified in the retry-after header
**Validates: Requirements 12.1, 12.2**

**Property 41: Publication staggering**
*For any* set of posts scheduled for the same time, the system should stagger their publication by 10-second intervals
**Validates: Requirements 12.4**

**Property 42: Rate limit logging**
*For any* API rate limit encounter (HTTP 429), the system should log the event for monitoring purposes
**Validates: Requirements 12.5**

## Error Handling

### Error Categories

**1. OAuth and Authentication Errors**
- Invalid authorization code
- Token exchange failures
- Expired tokens
- Missing Instagram Business Account on Facebook Page
- Invalid or revoked access tokens

**Error Response:**
```php
throw new OAuthException(
    message: "Failed to exchange authorization code",
    code: 401,
    previous: $exception
);
```

**2. Validation Errors**
- Invalid media type
- Unsupported file format
- Video duration out of bounds
- Caption exceeds character limit
- Past scheduling timestamp
- Missing required fields

**Error Response:**
```php
return back()->withErrors([
    'media' => 'Invalid file format. Only JPEG and PNG images are supported.'
])->withInput();
```

**3. Publishing Errors**
- Media container creation failure
- Publishing timeout (especially for videos)
- Instagram API errors
- Network failures
- Rate limiting (HTTP 429)

**Error Handling Strategy:**
```php
try {
    $creationId = $this->instagram->createMediaContainer(...);
    $mediaId = $this->instagram->publishMediaContainer(...);
} catch (InstagramApiException $e) {
    $this->post->incrementRetry();
    $this->post->markAsFailed($e->getMessage());
    
    if ($this->post->retry_count < 3) {
        $this->release($this->backoff[$this->post->retry_count]);
    } else {
        $this->notifyAdmin($this->post);
    }
}
```

**4. Storage Errors**
- Disk space exhaustion
- Permission issues
- File upload failures
- Missing symbolic link

**Error Response:**
```php
throw new StorageException(
    message: "Failed to store media file",
    code: 500,
    previous: $exception
);
```

### Error Logging

All errors should be logged with appropriate context:

```php
Log::error('Publishing failed', [
    'post_id' => $post->id,
    'instagram_account_id' => $post->instagram_account_id,
    'error' => $exception->getMessage(),
    'retry_count' => $post->retry_count,
    'trace' => $exception->getTraceAsString()
]);
```

### User Notifications

Failed publications should trigger notifications:

```php
$user->notify(new PostPublishingFailed($post));
```

Token expiration warnings:

```php
$user->notify(new TokenExpiringSoon($account));
```

## Testing Strategy

### Dual Testing Approach

The Instagram Scheduler requires both unit tests and property-based tests for comprehensive coverage:

- **Unit tests**: Verify specific examples, edge cases, and integration points
- **Property tests**: Verify universal properties across all inputs using randomized data

### Property-Based Testing Configuration

**Library**: [Pest PHP with Pest Plugin for Property Testing](https://pestphp.com/) or [PHPUnit with Eris](https://github.com/giorgiosironi/eris)

**Configuration**:
- Minimum 100 iterations per property test
- Each property test must reference its design document property
- Tag format: `Feature: instagram-scheduler, Property {number}: {property_text}`

**Example Property Test**:
```php
test('OAuth redirect contains required scopes', function () {
    // Feature: instagram-scheduler, Property 1: OAuth redirect contains required scopes
    
    forAll(
        Generator\elements(['user1', 'user2', 'admin'])
    )->then(function ($userId) {
        $response = $this->actingAs(User::find($userId))
            ->get(route('instagram.connect'));
        
        $redirectUrl = $response->headers->get('Location');
        
        expect($redirectUrl)
            ->toContain('instagram_basic')
            ->toContain('instagram_content_publish')
            ->toContain('pages_show_list')
            ->toContain('pages_read_engagement');
    });
})->repeat(100);
```

### Unit Testing Strategy

**Focus Areas**:
1. **OAuth Flow**: Test token exchange with mocked Meta API responses
2. **Validation**: Test edge cases for media upload, caption length, scheduling
3. **Publishing**: Test job execution with mocked Instagram API
4. **Error Handling**: Test retry logic, failure scenarios, notifications
5. **Integration**: Test controller → service → model interactions

**Example Unit Test**:
```php
test('video must be MP4 format with valid duration', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->create(['user_id' => $user->id]);
    
    // Test invalid format
    $response = $this->actingAs($user)->post(route('posts.store'), [
        'instagram_account_id' => $account->id,
        'media_type' => 'VIDEO',
        'media' => UploadedFile::fake()->create('video.avi', 1000),
        'caption' => 'Test video'
    ]);
    
    $response->assertSessionHasErrors('media');
    
    // Test duration too short
    $response = $this->actingAs($user)->post(route('posts.store'), [
        'instagram_account_id' => $account->id,
        'media_type' => 'VIDEO',
        'media' => UploadedFile::fake()->create('video.mp4', 1000, 'video/mp4'),
        'duration' => 2, // Less than 3 seconds
        'caption' => 'Test video'
    ]);
    
    $response->assertSessionHasErrors('media');
});
```

### Test Coverage Goals

- **Controllers**: 90%+ coverage
- **Services**: 95%+ coverage
- **Models**: 90%+ coverage
- **Jobs**: 95%+ coverage
- **Commands**: 85%+ coverage

### Integration Testing

Test complete flows:
1. OAuth connection flow (redirect → callback → token exchange → account storage)
2. Post creation flow (upload → validate → store → schedule)
3. Publishing flow (scheduler → job dispatch → API calls → status update)
4. Error recovery flow (failure → retry → backoff → final failure)

### Mocking Strategy

**Mock External APIs**:
- Meta OAuth endpoints
- Instagram Graph API endpoints
- Use Laravel HTTP fake for consistent mocking

```php
Http::fake([
    'graph.facebook.com/*/oauth/access_token' => Http::response([
        'access_token' => 'long_lived_token_123',
        'expires_in' => 5184000 // 60 days
    ]),
    'graph.facebook.com/*/me/accounts' => Http::response([
        'data' => [
            [
                'id' => 'page_123',
                'name' => 'Test Page',
                'instagram_business_account' => [
                    'id' => 'ig_123'
                ]
            ]
        ]
    ])
]);
```

### Performance Testing

- Test scheduler performance with 1000+ due posts
- Test concurrent job processing
- Test media upload with large files (up to 100MB videos)
- Monitor queue processing time

### Security Testing

- Test token encryption at rest
- Test authorization checks (users can only access their own accounts/posts)
- Test SQL injection prevention in queries
- Test file upload security (prevent malicious files)