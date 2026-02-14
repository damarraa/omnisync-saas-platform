# Implementation Plan: Instagram Scheduler

## Overview

This implementation plan breaks down the Instagram Scheduler system into discrete, incremental coding tasks. The system will be built using Laravel 12 and PHP 8.3+, following clean architecture principles with a service layer pattern. Each task builds on previous work, with property-based tests integrated throughout to validate correctness early.

## Tasks

- [x] 1. Set up project structure and database schema
  - Create Laravel 12 project with PHP 8.3+ configuration
  - Configure database connection for MySQL with InnoDB engine
  - Create migration for `instagram_accounts` table with all required fields (id, user_id, instagram_business_id, username, name, access_token, token_expires_at, page_id, page_name, timestamps)
  - Add indexes to instagram_accounts: unique on instagram_business_id, composite on (user_id, instagram_business_id)
  - Create migration for `scheduled_posts` table with all required fields (id, user_id, instagram_account_id, media_type, media_path, caption, scheduled_at, published_at, instagram_media_id, status, retry_count, error_log, timestamps)
  - Add indexes to scheduled_posts: composite on (status, scheduled_at), composite on (user_id, status)
  - Create MediaType enum with values: IMAGE, VIDEO, REEL
  - Create PostStatus enum with values: DRAFT, SCHEDULED, PUBLISHED, FAILED
  - Configure database queue driver in config/queue.php
  - Configure public storage disk and create symbolic link (php artisan storage:link)
  - _Requirements: 1.7, 1.8, 2.4, 4.4, 10.1, 11.1, 11.2_

- [ ] 2. Implement core models and relationships
  - [x] 2.1 Create InstagramAccount model
    - Define belongsTo(User::class) relationship
    - Define hasMany(ScheduledPost::class) relationship
    - Implement isTokenExpired(): bool method
    - Implement isTokenExpiringSoon(int $days = 7): bool method
    - Implement scopeForUser(Builder $query, int $userId): Builder
    - Add fillable fields and casts (token_expires_at as datetime)
    - _Requirements: 1.7, 1.8, 2.1, 2.2, 2.3, 7.1_
  
  - [ ]* 2.2 Write property test for InstagramAccount token validation
    - **Property 6: Token expiration validation**
    - **Validates: Requirements 2.2, 2.3**
  
  - [x] 2.3 Create ScheduledPost model
    - Define belongsTo(User::class) and belongsTo(InstagramAccount::class) relationships
    - Implement isDue(): bool method
    - Implement canBeEdited(): bool method (true for DRAFT/SCHEDULED)
    - Implement canBeDeleted(): bool method (true for all statuses)
    - Implement markAsPublished(string $mediaId): void method
    - Implement markAsFailed(string $error): void method
    - Implement incrementRetry(): void method
    - Implement scopeDueForPublishing(Builder $query): Builder
    - Implement scopeForUser(Builder $query, int $userId): Builder
    - Add fillable fields and casts (scheduled_at, published_at as datetime, media_type as MediaType enum, status as PostStatus enum)
    - _Requirements: 4.1, 4.2, 4.3, 4.5, 5.1, 5.8, 6.1, 8.1, 8.3, 8.4_
  
  - [ ]* 2.4 Write property tests for ScheduledPost
    - **Property 14: Status assignment based on scheduling**
    - **Property 15: Scheduled post initialization**
    - **Validates: Requirements 4.2, 4.3, 4.5**

- [ ] 3. Implement StorageService for media management
  - [x] 3.1 Create StorageService class in app/Services
    - Implement storeMedia(UploadedFile $file, string $type): string method
    - Generate unique filenames using hash and timestamp
    - Implement getPublicUrl(string $path): string method using Storage::url()
    - Implement deleteMedia(string $path): bool method
    - Implement generateDatePath(): string method (format: Y/m/d)
    - Store files in public disk with date-based subdirectories
    - _Requirements: 3.4, 3.5, 5.9, 11.1, 11.3, 11.4, 11.5_
  
  - [ ]* 3.2 Write property tests for StorageService
    - **Property 10: Media storage with unique filenames**
    - **Property 37: Public storage location**
    - **Property 38: Public URL generation**
    - **Property 39: Date-based file organization**
    - **Validates: Requirements 3.4, 3.5, 11.1, 11.3, 11.4_

- [x] 4. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 5. Implement InstagramService for API interactions
  - [x] 5.1 Create InstagramService class in app/Services
    - Configure HTTP client with base URL: https://graph.facebook.com/v19.0
    - Implement exchangeCodeForToken(string $code): array method
    - Implement exchangeForLongLivedToken(string $shortLivedToken): array method
    - Implement isTokenExpired(Carbon $expiresAt): bool method
    - Implement isTokenExpiringSoon(Carbon $expiresAt, int $days = 7): bool method
    - Use config values for app_id, app_secret, redirect_uri
    - _Requirements: 1.2, 1.3, 2.1, 2.2, 2.3_
  
  - [ ]* 5.2 Write property test for token exchange chain
    - **Property 2: Token exchange chain produces long-lived token**
    - **Validates: Requirements 1.2, 1.3, 2.1**
  
  - [x] 5.3 Add Facebook Pages and Instagram account discovery
    - Implement fetchUserPages(string $accessToken): array method
    - Call GET /me/accounts with fields: id,name,instagram_business_account
    - Implement findInstagramAccount(array $pages, string $accessToken): ?array method
    - Filter pages to find those with instagram_business_account field
    - Return array with instagram_business_id, username, name, page_id, page_name
    - _Requirements: 1.4, 1.5, 1.6_
  
  - [ ]* 5.4 Write property test for page filtering
    - **Property 3: Page filtering identifies Instagram Business Accounts**
    - **Validates: Requirements 1.5**
  
  - [x] 5.5 Add media container and publishing methods
    - Implement createMediaContainer(string $igUserId, string $accessToken, string $mediaUrl, string $caption, string $mediaType): string method
    - POST to /{ig-user-id}/media with image_url or video_url based on mediaType
    - Return creation_id from response
    - Implement publishMediaContainer(string $igUserId, string $accessToken, string $creationId): string method
    - POST to /{ig-user-id}/media_publish with creation_id parameter
    - Return instagram_media_id from response
    - Add rate limit error handling for HTTP 429 responses
    - Parse retry-after header and throw custom exception with delay
    - _Requirements: 5.4, 5.5, 5.6, 12.1, 12.2_
  
  - [ ]* 5.6 Write property tests for media operations
    - **Property 19: Media container creation with correct parameters**
    - **Property 40: Rate limit error handling**
    - **Validates: Requirements 5.4, 5.5, 12.1, 12.2**

- [ ] 6. Implement OAuth connection flow
  - [ ] 6.1 Create InstagramConnectController in app/Http/Controllers
    - Implement redirect(): RedirectResponse method
    - Generate Meta OAuth URL with scopes: instagram_basic, instagram_content_publish, pages_show_list, pages_read_engagement
    - Implement callback(Request $request): RedirectResponse method
    - Extract authorization code from request
    - Call InstagramService->exchangeCodeForToken()
    - Call InstagramService->exchangeForLongLivedToken()
    - Call InstagramService->fetchUserPages()
    - Call InstagramService->findInstagramAccount()
    - Store account data in InstagramAccount model with user_id association
    - Handle case where no Instagram Business Account is found (return error)
    - Implement disconnect(InstagramAccount $account): RedirectResponse method
    - Delete account record
    - _Requirements: 1.1, 1.2, 1.3, 1.4, 1.5, 1.6, 1.7, 1.8, 7.3_
  
  - [ ]* 6.2 Write property tests for OAuth flow
    - **Property 1: OAuth redirect contains required scopes**
    - **Property 4: Account data persistence is complete**
    - **Property 5: Instagram Business Account uniqueness**
    - **Validates: Requirements 1.1, 1.7, 1.8, 2.4, 2.5**
  
  - [ ] 6.3 Add routes for OAuth flow
    - Define GET /instagram/connect route to InstagramConnectController@redirect
    - Define GET /instagram/callback route to InstagramConnectController@callback
    - Define DELETE /instagram/accounts/{account} route to InstagramConnectController@disconnect
    - Apply auth middleware to all routes
    - _Requirements: 1.1_

- [ ] 7. Implement post management validation
  - [ ] 7.1 Create StorePostRequest form request
    - Validate instagram_account_id: required, exists in instagram_accounts table, belongs to authenticated user
    - Validate media_type: required, in [IMAGE, VIDEO, REEL]
    - Validate media: required, file, for IMAGE: mimes:jpeg,png, for VIDEO: mimes:mp4
    - Validate video duration: between 3 seconds and 3600 seconds (60 minutes)
    - Validate caption: nullable, string, max:2200
    - Validate scheduled_at: nullable, date, after:now
    - _Requirements: 3.1, 3.2, 3.3, 3.6, 4.1_
  
  - [ ] 7.2 Create UpdatePostRequest form request
    - Same validation as StorePostRequest
    - Add authorization check: post must be DRAFT or SCHEDULED status
    - Make media field optional (only required if changing media)
    - _Requirements: 3.1, 3.2, 3.3, 3.6, 4.1, 8.3, 8.4_
  
  - [ ]* 7.3 Write property tests for validation
    - **Property 7: Media type validation**
    - **Property 8: Image format validation**
    - **Property 9: Video validation**
    - **Property 11: Caption length validation**
    - **Property 13: Future scheduling validation**
    - **Validates: Requirements 3.1, 3.2, 3.3, 3.6, 4.1**

- [ ] 8. Implement PostController for post management
  - [ ] 8.1 Create PostController in app/Http/Controllers
    - Implement index(): View method to display user's posts using scopeForUser()
    - Implement create(): View method to show post creation form
    - Implement store(StorePostRequest $request, StorageService $storage): RedirectResponse method
    - Store media file using StorageService->storeMedia()
    - Create ScheduledPost with media_path, user_id, instagram_account_id
    - Set status to SCHEDULED if scheduled_at provided, otherwise DRAFT
    - Initialize retry_count to 0 and published_at to NULL
    - Implement edit(ScheduledPost $post): View method with authorization check
    - Implement update(UpdatePostRequest $request, ScheduledPost $post, StorageService $storage): RedirectResponse method
    - Check canBeEdited() before allowing updates
    - If new media uploaded, delete old media and store new one
    - Implement destroy(ScheduledPost $post, StorageService $storage): RedirectResponse method
    - If status is DRAFT or SCHEDULED, delete both record and media file
    - If status is PUBLISHED, delete only record (keep media for audit)
    - _Requirements: 3.4, 3.5, 3.7, 3.8, 4.2, 4.3, 4.5, 8.1, 8.2, 8.3, 8.4, 8.5, 8.6_
  
  - [ ]* 8.2 Write property tests for PostController
    - **Property 12: Media ownership association**
    - **Property 30: Post filtering by user**
    - **Property 31: Post display completeness**
    - **Property 32: Edit permissions based on status**
    - **Property 33: Deletion behavior based on status**
    - **Validates: Requirements 3.7, 3.8, 8.1, 8.2, 8.3, 8.4, 8.5, 8.6**
  
  - [ ] 8.3 Add routes for post management
    - Define resource routes: Route::resource('posts', PostController::class)
    - Apply auth middleware
    - Apply policy authorization for edit, update, destroy actions
    - _Requirements: 8.1_

- [ ] 9. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 10. Implement account management
  - [ ] 10.1 Create AccountController in app/Http/Controllers
    - Implement index(): View method
    - Query InstagramAccount using scopeForUser()
    - Display username, name, page_name for each account
    - Display token expiration status using isTokenExpired() and isTokenExpiringSoon()
    - _Requirements: 7.1, 7.2_
  
  - [ ] 10.2 Add cascade logic for account disconnection
    - Update InstagramConnectController->disconnect() method
    - Query all ScheduledPost records with status DRAFT or SCHEDULED for the account
    - Set their status to FAILED with error_log: "Account disconnected"
    - Delete the InstagramAccount record
    - _Requirements: 7.3, 7.4_
  
  - [ ]* 10.3 Write property tests for account management
    - **Property 26: Account filtering by user**
    - **Property 27: Account display completeness**
    - **Property 28: Account disconnection cascade**
    - **Property 29: Multiple account support**
    - **Validates: Requirements 7.1, 7.2, 7.3, 7.4, 7.5**
  
  - [ ] 10.4 Add route for account listing
    - Define GET /accounts route to AccountController@index
    - Apply auth middleware
    - _Requirements: 7.1_

- [ ] 11. Implement publishing job
  - [ ] 11.1 Create PublishPostJob in app/Jobs
    - Set public int $tries = 3
    - Set public array $backoff = [60, 300, 600] (1min, 5min, 10min)
    - Set public string $queue = 'instagram-publishing'
    - Accept ScheduledPost $post in constructor
    - Implement handle(InstagramService $instagram, StorageService $storage): void method
    - Load post with instagramAccount relationship
    - Validate token not expired using isTokenExpired()
    - If expired, throw exception with message "Access token expired"
    - Get public URL for media using StorageService->getPublicUrl()
    - Call InstagramService->createMediaContainer() with media URL and caption
    - If media_type is VIDEO, sleep for 60 seconds
    - Call InstagramService->publishMediaContainer() with creation_id
    - Call post->markAsPublished() with returned instagram_media_id
    - Set published_at to now()
    - Call StorageService->deleteMedia() to clean up local file
    - _Requirements: 5.2, 5.3, 5.4, 5.5, 5.6, 5.7, 5.8, 5.9, 10.2, 10.5_
  
  - [ ] 11.2 Add error handling and retry logic
    - Wrap handle() logic in try-catch block
    - On exception, call post->incrementRetry()
    - Store exception message in post->error_log
    - If retry_count < 3, call $this->release($backoff[retry_count])
    - If retry_count >= 3, call post->markAsFailed() and dispatch notification
    - Implement failed(Throwable $exception): void method
    - Ensure post status is set to FAILED
    - Log error with post_id, instagram_account_id, error message, and trace
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 6.5, 6.6, 10.3, 10.4_
  
  - [ ]* 11.3 Write property tests for PublishPostJob
    - **Property 18: Token validation before publishing**
    - **Property 20: Video processing delay**
    - **Property 21: Successful publication updates**
    - **Property 22: Retry tracking on failure**
    - **Property 23: Exponential backoff retry logic**
    - **Property 24: Retry limit enforcement**
    - **Property 25: Expired token error handling**
    - **Validates: Requirements 5.3, 5.7, 5.8, 5.9, 6.1, 6.2, 6.3, 6.4, 6.5, 6.6, 10.3, 10.4**

- [ ] 12. Implement scheduler command
  - [ ] 12.1 Create PublishScheduledPostsCommand in app/Console/Commands
    - Set protected $signature = 'instagram:publish-scheduled'
    - Set protected $description = 'Publish scheduled Instagram posts that are due'
    - Implement handle(): int method
    - Query ScheduledPost using scopeDueForPublishing()
    - Use database transaction to prevent race conditions
    - For each due post, dispatch PublishPostJob::dispatch($post)
    - Log the number of posts dispatched
    - Wrap in try-catch to handle errors gracefully
    - Continue processing remaining posts if one fails
    - Return Command::SUCCESS
    - _Requirements: 5.1, 5.2, 9.1, 9.2, 9.3, 9.4, 9.5_
  
  - [ ] 12.2 Add publication staggering for simultaneous posts
    - Group due posts by scheduled_at timestamp
    - For posts with same scheduled_at, add 10-second delays between dispatches
    - Use PublishPostJob::dispatch($post)->delay(now()->addSeconds($delay))
    - _Requirements: 12.4_
  
  - [ ]* 12.3 Write property tests for scheduler
    - **Property 16: Due post selection**
    - **Property 17: Job dispatching for due posts**
    - **Property 35: Scheduler logging**
    - **Property 36: Error resilience in scheduler**
    - **Property 41: Publication staggering**
    - **Validates: Requirements 5.1, 5.2, 9.3, 9.5, 12.4**
  
  - [ ] 12.4 Register command in app/Console/Kernel.php
    - Add to schedule() method: $schedule->command('instagram:publish-scheduled')->everyMinute()->withoutOverlapping()
    - _Requirements: 9.1, 9.4_

- [ ] 13. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 14. Implement notifications
  - [ ] 14.1 Create PostPublishingFailed notification
    - Create app/Notifications/PostPublishingFailed.php
    - Accept ScheduledPost in constructor
    - Implement via() method returning ['mail', 'database']
    - Implement toMail() method with post details and error message
    - Implement toArray() method for database storage
    - _Requirements: 6.5_
  
  - [ ] 14.2 Create TokenExpiringSoon notification
    - Create app/Notifications/TokenExpiringSoon.php
    - Accept InstagramAccount in constructor
    - Implement via() method returning ['mail', 'database']
    - Implement toMail() method with account details and expiration date
    - Implement toArray() method for database storage
    - _Requirements: 2.3_
  
  - [ ] 14.3 Integrate notifications into PublishPostJob
    - In failed() method, dispatch PostPublishingFailed notification to post owner
    - _Requirements: 6.5_
  
  - [ ] 14.4 Create command to check token expiration
    - Create CheckTokenExpirationCommand
    - Query all InstagramAccount records where isTokenExpiringSoon() returns true
    - Dispatch TokenExpiringSoon notification to account owner
    - Schedule to run daily
    - _Requirements: 2.3_

- [ ] 15. Add comprehensive logging
  - [ ] 15.1 Add logging to InstagramService
    - Log all API requests with endpoint, method, and parameters
    - Log all API responses with status code and body
    - Log rate limit encounters (HTTP 429) with retry-after value
    - Use Log::info() for successful requests
    - Use Log::warning() for rate limits
    - Use Log::error() for failures
    - _Requirements: 12.5_
  
  - [ ] 15.2 Add logging to PublishPostJob
    - Log job start with post_id and instagram_account_id
    - Log successful publication with instagram_media_id
    - Log failures with error message and retry_count
    - Log final failure after 3 attempts
    - _Requirements: 6.2, 9.3_
  
  - [ ]* 15.3 Write property test for rate limit logging
    - **Property 42: Rate limit logging**
    - **Validates: Requirements 12.5**

- [ ] 16. Create views and UI components
  - [ ] 16.1 Create OAuth connection views
    - Create resources/views/instagram/connect.blade.php
    - Add button to initiate OAuth flow linking to /instagram/connect
    - Create resources/views/instagram/callback-success.blade.php for success feedback
    - Create resources/views/instagram/callback-error.blade.php for error feedback
    - _Requirements: 1.1_
  
  - [ ] 16.2 Create account management views
    - Create resources/views/accounts/index.blade.php
    - Display table with columns: username, name, page_name, token status
    - Add visual indicators for expired/expiring tokens (red/yellow badges)
    - Add disconnect button for each account with confirmation modal
    - _Requirements: 7.1, 7.2, 7.3_
  
  - [ ] 16.3 Create post management views
    - Create resources/views/posts/index.blade.php with post listing
    - Add filters for status (DRAFT, SCHEDULED, PUBLISHED, FAILED)
    - Display media preview, caption (truncated), scheduled_at, status, account username
    - Create resources/views/posts/create.blade.php with form
    - Add media upload field with preview
    - Add caption textarea with character counter (max 2200)
    - Add scheduled_at datetime picker
    - Add instagram_account_id dropdown
    - Create resources/views/posts/edit.blade.php
    - Disable form fields if status is PUBLISHED or FAILED
    - Add delete button with confirmation modal
    - _Requirements: 8.1, 8.2, 8.3, 8.4, 8.5, 8.6_

- [ ] 17. Final integration testing
  - [ ]* 17.1 Write integration test for complete OAuth flow
    - Test: redirect → callback → token exchange → account storage
    - Mock Meta OAuth endpoints
    - Verify account stored with all required fields
    - Verify user association
    - _Requirements: 1.1, 1.2, 1.3, 1.4, 1.5, 1.6, 1.7, 1.8_
  
  - [ ]* 17.2 Write integration test for complete publishing flow
    - Test: scheduler → job dispatch → API calls → status update → cleanup
    - Create scheduled post due for publication
    - Run scheduler command
    - Mock Instagram API endpoints
    - Verify job dispatched
    - Verify status updated to PUBLISHED
    - Verify media file deleted
    - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.8, 5.9_
  
  - [ ]* 17.3 Write integration test for error recovery flow
    - Test: failure → retry → backoff → final failure → notification
    - Create scheduled post
    - Mock Instagram API to fail
    - Dispatch PublishPostJob
    - Verify retry_count incremented
    - Verify error_log populated
    - Verify job re-queued with backoff
    - Simulate 3 failures
    - Verify status set to FAILED
    - Verify notification sent
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 6.5_
  
  - [ ] 17.4 Run all tests and verify coverage
    - Run php artisan test
    - Ensure all unit tests pass
    - Ensure all property tests pass (minimum 100 iterations each)
    - Run coverage report: php artisan test --coverage
    - Verify coverage goals: 90%+ controllers, 95%+ services, 90%+ models, 95%+ jobs

- [ ] 18. Final checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

## Notes

- Tasks marked with `*` are optional and can be skipped for faster MVP
- Each task references specific requirements for traceability
- Property tests validate universal correctness properties with minimum 100 iterations
- Unit tests validate specific examples, edge cases, and integration points
- Checkpoints ensure incremental validation and provide opportunities for user feedback
- All property tests must include a comment tag: `Feature: instagram-scheduler, Property {number}: {property_text}`
- The implementation uses Laravel 12, PHP 8.3+, MySQL with InnoDB engine, and the database queue driver
- Media files are stored in public storage with symbolic linking for HTTP access
- The scheduler command runs every minute via Laravel's task scheduling (requires cron job)
- Publishing jobs use exponential backoff (1min, 5min, 10min) with a maximum of 3 attempts
- Queue workers must be running: php artisan queue:work --queue=instagram-publishing
- For property-based testing, use Pest PHP with property testing plugin or PHPUnit with Eris library
