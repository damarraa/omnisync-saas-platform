# Requirements Document: Instagram Scheduler

## Introduction

The Instagram Scheduler is a "Set & Forget" system that enables administrators to manage multiple Instagram Business Accounts and schedule content for automatic publication. The system handles the complete Meta/Instagram Business OAuth flow, including token exchange and refresh, media upload, scheduling, and automated publishing at specified times.

## Glossary

- **System**: The Instagram Scheduler application
- **Admin**: A user with permission to manage Instagram accounts and schedule posts
- **Instagram_Business_Account**: An Instagram account configured for business use and linked to a Facebook Page
- **Short_Lived_Token**: An OAuth access token valid for 1 hour
- **Long_Lived_Token**: An OAuth access token valid for 60 days
- **Media_Container**: A temporary Instagram API object that holds media before publication
- **Scheduler**: The Laravel command that runs every minute to check for due posts
- **Publisher**: The queue job that handles actual post publication to Instagram
- **Meta_App**: The Facebook/Meta application configured with Instagram Graph API access

## Requirements

### Requirement 1: OAuth Connection Flow

**User Story:** As an admin, I want to connect my Instagram Business Account via OAuth, so that the system can publish content on my behalf.

#### Acceptance Criteria

1. WHEN an admin initiates the connection flow, THE System SHALL redirect to Meta OAuth with scopes instagram_basic, instagram_content_publish, pages_show_list, and pages_read_engagement
2. WHEN Meta returns an authorization code, THE System SHALL exchange it for a Short_Lived_Token via the Meta OAuth endpoint
3. WHEN a Short_Lived_Token is received, THE System SHALL exchange it for a Long_Lived_Token using grant_type fb_exchange_token
4. WHEN a Long_Lived_Token is obtained, THE System SHALL fetch the user's Facebook Pages via the /me/accounts endpoint
5. WHEN Facebook Pages are retrieved, THE System SHALL identify pages with an instagram_business_account field
6. IF no pages with Instagram Business Accounts are found, THEN THE System SHALL return an error message indicating no eligible accounts
7. WHEN an Instagram Business Account is identified, THE System SHALL store the instagram_business_id, username, name, access_token, token_expires_at, page_id, and page_name in the instagram_accounts table
8. THE System SHALL associate the connected account with the authenticated user via user_id foreign key

### Requirement 2: Token Management

**User Story:** As a system administrator, I want tokens to be managed automatically, so that publishing continues without manual intervention.

#### Acceptance Criteria

1. WHEN storing a Long_Lived_Token, THE System SHALL calculate and store the expiration timestamp as 60 days from the current time
2. WHEN a publishing operation is attempted, THE System SHALL validate that the access_token has not expired
3. IF a token has expired or will expire within 7 days, THEN THE System SHALL notify the admin to reconnect the account
4. THE System SHALL prevent duplicate Instagram Business Account connections by enforcing uniqueness on instagram_business_id
5. WHEN an admin reconnects an existing account, THE System SHALL update the existing record rather than create a duplicate

### Requirement 3: Media Upload and Validation

**User Story:** As an admin, I want to upload photos and videos with captions, so that I can prepare content for scheduling.

#### Acceptance Criteria

1. WHEN an admin uploads media, THE System SHALL validate the media_type as one of IMAGE, VIDEO, or REEL
2. WHEN an image is uploaded, THE System SHALL validate that the file format is JPEG or PNG
3. WHEN a video is uploaded, THE System SHALL validate that the file format is MP4 and duration is between 3 seconds and 60 minutes
4. WHEN media is uploaded, THE System SHALL store the file in the public storage disk with a unique filename
5. WHEN media is stored, THE System SHALL save the storage path in the media_path field
6. WHEN a caption is provided, THE System SHALL validate that it does not exceed 2200 characters
7. THE System SHALL associate the uploaded media with the authenticated user via user_id foreign key
8. THE System SHALL associate the uploaded media with the selected Instagram account via instagram_account_id foreign key

### Requirement 4: Post Scheduling

**User Story:** As an admin, I want to schedule posts for future publication, so that content is published automatically at optimal times.

#### Acceptance Criteria

1. WHEN an admin sets a schedule time, THE System SHALL validate that the scheduled_at timestamp is in the future
2. WHEN a post is scheduled, THE System SHALL set the status to SCHEDULED
3. WHEN a post is created without a schedule time, THE System SHALL set the status to DRAFT
4. THE System SHALL create a database index on the combination of status and scheduled_at for efficient querying
5. WHEN a scheduled post is saved, THE System SHALL initialize retry_count to 0 and published_at to NULL

### Requirement 5: Automated Publishing

**User Story:** As an admin, I want the system to automatically publish scheduled posts at the correct time, so that I don't need to manually trigger publication.

#### Acceptance Criteria

1. WHEN the Scheduler command runs, THE System SHALL select all posts where status equals SCHEDULED and scheduled_at is less than or equal to the current time
2. WHEN due posts are identified, THE System SHALL dispatch a Publisher job for each post
3. WHEN the Publisher job executes, THE System SHALL validate that the associated access_token has not expired
4. WHEN publishing an image, THE System SHALL create a Media_Container by posting to the Instagram Graph API endpoint /{ig-user-id}/media with image_url and caption parameters
5. WHEN publishing a video, THE System SHALL create a Media_Container by posting to /{ig-user-id}/media with video_url and caption parameters
6. WHEN a Media_Container is created, THE System SHALL publish it by posting to /{ig-user-id}/media_publish with the creation_id parameter
7. WHEN a video Media_Container is created, THE System SHALL wait at least 60 seconds before attempting to publish
8. WHEN a post is successfully published, THE System SHALL update the status to PUBLISHED, store the instagram_media_id, and set published_at to the current timestamp
9. WHEN a post is successfully published, THE System SHALL delete the local media file from storage

### Requirement 6: Error Handling and Retry Logic

**User Story:** As a system administrator, I want failed publications to be retried automatically, so that temporary issues don't result in missed posts.

#### Acceptance Criteria

1. WHEN a publishing attempt fails, THE System SHALL increment the retry_count field
2. WHEN a publishing attempt fails, THE System SHALL store the error message in the error_log field
3. WHEN retry_count is less than 3, THE System SHALL re-queue the Publisher job with exponential backoff delays of 1 minute, 5 minutes, and 10 minutes
4. WHEN retry_count reaches 3, THE System SHALL set the status to FAILED and stop retrying
5. WHEN a post status is set to FAILED, THE System SHALL notify the admin via the application's notification system
6. IF an access_token is expired during publishing, THEN THE System SHALL set the status to FAILED and include a token expiration message in error_log

### Requirement 7: Account Management

**User Story:** As an admin, I want to manage multiple Instagram Business Accounts, so that I can schedule content across different brands or clients.

#### Acceptance Criteria

1. WHEN an admin views their connected accounts, THE System SHALL display all Instagram accounts associated with their user_id
2. WHEN displaying connected accounts, THE System SHALL show the username, name, page_name, and token expiration status
3. WHEN an admin disconnects an account, THE System SHALL delete the record from the instagram_accounts table
4. WHEN an account is disconnected, THE System SHALL set all associated scheduled posts to FAILED status
5. THE System SHALL allow an admin to connect multiple Instagram Business Accounts under a single user account

### Requirement 8: Post Management

**User Story:** As an admin, I want to view, edit, and delete scheduled posts, so that I can manage my content calendar effectively.

#### Acceptance Criteria

1. WHEN an admin views their scheduled posts, THE System SHALL display posts filtered by their user_id
2. WHEN displaying posts, THE System SHALL show media preview, caption, scheduled_at, status, and associated Instagram account
3. WHEN an admin edits a post with status DRAFT or SCHEDULED, THE System SHALL allow modification of media, caption, scheduled_at, and instagram_account_id
4. WHEN an admin edits a post with status PUBLISHED or FAILED, THE System SHALL prevent modifications
5. WHEN an admin deletes a post with status DRAFT or SCHEDULED, THE System SHALL delete the database record and associated media file
6. WHEN an admin deletes a post with status PUBLISHED, THE System SHALL only delete the database record and keep the media file for audit purposes

### Requirement 9: Scheduler Command Execution

**User Story:** As a system administrator, I want the scheduler to run reliably every minute, so that posts are published on time.

#### Acceptance Criteria

1. THE System SHALL register a Laravel scheduled command that executes every minute
2. WHEN the scheduled command runs, THE System SHALL use database transactions to prevent race conditions
3. WHEN the scheduled command runs, THE System SHALL log the number of posts dispatched for publishing
4. THE System SHALL ensure only one instance of the scheduled command runs at a time using Laravel's withoutOverlapping feature
5. WHEN the scheduled command encounters an error, THE System SHALL log the error and continue processing remaining posts

### Requirement 10: Queue Job Processing

**User Story:** As a system administrator, I want publishing jobs to be processed reliably via the queue system, so that the application remains responsive.

#### Acceptance Criteria

1. THE System SHALL use the database queue driver for job processing
2. WHEN a Publisher job is dispatched, THE System SHALL assign it to a dedicated instagram-publishing queue
3. WHEN a Publisher job fails, THE System SHALL implement exponential backoff with delays of 1 minute, 5 minutes, and 10 minutes
4. THE System SHALL limit Publisher job attempts to a maximum of 3 tries
5. WHEN a Publisher job is processing, THE System SHALL lock the associated post record to prevent duplicate processing

### Requirement 11: Media Storage and Access

**User Story:** As an admin, I want uploaded media to be accessible via public URLs, so that Instagram can retrieve the files during publishing.

#### Acceptance Criteria

1. THE System SHALL store uploaded media files in the public storage disk
2. THE System SHALL create a symbolic link from public/storage to storage/app/public
3. WHEN generating a Media_Container, THE System SHALL provide the full public URL to the media file
4. THE System SHALL organize media files in subdirectories by date to prevent directory bloat
5. WHEN a post is successfully published, THE System SHALL delete the media file to conserve storage space

### Requirement 12: API Rate Limiting and Throttling

**User Story:** As a system administrator, I want the system to respect Instagram API rate limits, so that the application doesn't get blocked.

#### Acceptance Criteria

1. WHEN making Instagram API requests, THE System SHALL implement retry logic for rate limit errors (HTTP 429)
2. WHEN a rate limit error is encountered, THE System SHALL wait for the duration specified in the retry-after header before retrying
3. THE System SHALL limit concurrent publishing jobs to 5 simultaneous executions
4. WHEN multiple posts are scheduled for the same time, THE System SHALL stagger their publication by 10-second intervals
5. THE System SHALL log all API rate limit encounters for monitoring purposes
