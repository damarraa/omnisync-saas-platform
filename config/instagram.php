<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Instagram API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for Instagram Graph API integration
    |
    */

    'app_id' => env('INSTAGRAM_APP_ID'),
    'app_secret' => env('INSTAGRAM_APP_SECRET'),
    'redirect_uri' => env('INSTAGRAM_REDIRECT_URI', env('APP_URL') . '/instagram/callback'),
    'api_version' => env('INSTAGRAM_API_VERSION', 'v19.0'),
    'api_base_url' => env('INSTAGRAM_API_BASE_URL', 'https://graph.facebook.com'),

    /*
    |--------------------------------------------------------------------------
    | OAuth Scopes
    |--------------------------------------------------------------------------
    |
    | Required scopes for Instagram Business Account access
    |
    */

    'scopes' => [
        'instagram_basic',
        'instagram_content_publish',
        'pages_show_list',
        'pages_read_engagement',
    ],

    /*
    |--------------------------------------------------------------------------
    | Token Configuration
    |--------------------------------------------------------------------------
    |
    | Token expiration and refresh settings
    |
    */

    'token_expiration_days' => 60,
    'token_expiration_warning_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Publishing Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for post publishing
    |
    */

    'video_processing_delay' => 60, // seconds
    'max_retry_attempts' => 3,
    'retry_backoff' => [60, 300, 600], // 1min, 5min, 10min in seconds
    'max_concurrent_jobs' => 5,
    'stagger_delay' => 10, // seconds between simultaneous posts

];
