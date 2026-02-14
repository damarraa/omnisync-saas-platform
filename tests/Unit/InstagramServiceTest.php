<?php

namespace Tests\Unit;

use App\Services\InstagramService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstagramServiceTest extends TestCase
{
    protected InstagramService $instagramService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->instagramService = new InstagramService();
    }

    public function test_exchange_code_for_token_makes_correct_api_call(): void
    {
        Http::fake([
            '*/oauth/access_token*' => Http::response([
                'access_token' => 'short_lived_token_123',
                'token_type' => 'bearer',
            ], 200),
        ]);

        $result = $this->instagramService->exchangeCodeForToken('auth_code_123');

        $this->assertArrayHasKey('access_token', $result);
        $this->assertEquals('short_lived_token_123', $result['access_token']);
        $this->assertEquals('bearer', $result['token_type']);

        Http::assertSent(function ($request) {
            $url = $request->url();
            return str_contains($url, '/oauth/access_token') &&
                   str_contains($url, 'client_id=' . config('instagram.app_id')) &&
                   str_contains($url, 'client_secret=' . config('instagram.app_secret')) &&
                   str_contains($url, 'code=auth_code_123') &&
                   str_contains($url, 'redirect_uri=');
        });
    }

    public function test_exchange_for_long_lived_token_makes_correct_api_call(): void
    {
        Http::fake([
            '*/oauth/access_token*' => Http::response([
                'access_token' => 'long_lived_token_456',
                'token_type' => 'bearer',
                'expires_in' => 5184000, // 60 days in seconds
            ], 200),
        ]);

        $result = $this->instagramService->exchangeForLongLivedToken('short_lived_token_123');

        $this->assertArrayHasKey('access_token', $result);
        $this->assertEquals('long_lived_token_456', $result['access_token']);
        $this->assertArrayHasKey('expires_in', $result);
        $this->assertEquals(5184000, $result['expires_in']);

        Http::assertSent(function ($request) {
            $url = $request->url();
            return str_contains($url, '/oauth/access_token') &&
                   str_contains($url, 'grant_type=fb_exchange_token') &&
                   str_contains($url, 'client_id=' . config('instagram.app_id')) &&
                   str_contains($url, 'client_secret=' . config('instagram.app_secret')) &&
                   str_contains($url, 'fb_exchange_token=short_lived_token_123');
        });
    }

    public function test_is_token_expired_returns_true_for_past_date(): void
    {
        $expiresAt = Carbon::now()->subDay();

        $result = $this->instagramService->isTokenExpired($expiresAt);

        $this->assertTrue($result);
    }

    public function test_is_token_expired_returns_false_for_future_date(): void
    {
        $expiresAt = Carbon::now()->addDay();

        $result = $this->instagramService->isTokenExpired($expiresAt);

        $this->assertFalse($result);
    }

    public function test_is_token_expired_returns_true_for_current_moment(): void
    {
        // A token that expires "now" should be considered expired
        $expiresAt = Carbon::now()->subSecond();

        $result = $this->instagramService->isTokenExpired($expiresAt);

        $this->assertTrue($result);
    }

    public function test_is_token_expiring_soon_returns_true_within_threshold(): void
    {
        $expiresAt = Carbon::now()->addDays(5);

        $result = $this->instagramService->isTokenExpiringSoon($expiresAt, 7);

        $this->assertTrue($result);
    }

    public function test_is_token_expiring_soon_returns_false_beyond_threshold(): void
    {
        $expiresAt = Carbon::now()->addDays(10);

        $result = $this->instagramService->isTokenExpiringSoon($expiresAt, 7);

        $this->assertFalse($result);
    }

    public function test_is_token_expiring_soon_uses_default_threshold(): void
    {
        $expiresAt = Carbon::now()->addDays(6);

        $result = $this->instagramService->isTokenExpiringSoon($expiresAt);

        $this->assertTrue($result);
    }

    public function test_is_token_expiring_soon_returns_true_for_expired_token(): void
    {
        $expiresAt = Carbon::now()->subDay();

        $result = $this->instagramService->isTokenExpiringSoon($expiresAt, 7);

        $this->assertTrue($result);
    }

    public function test_is_token_expiring_soon_with_custom_threshold(): void
    {
        $expiresAt = Carbon::now()->addDays(20);

        $result = $this->instagramService->isTokenExpiringSoon($expiresAt, 30);

        $this->assertTrue($result);
    }

    public function test_fetch_user_pages_makes_correct_api_call(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'data' => [
                    [
                        'id' => 'page_123',
                        'name' => 'Test Page',
                        'instagram_business_account' => [
                            'id' => 'ig_business_123',
                        ],
                    ],
                    [
                        'id' => 'page_456',
                        'name' => 'Another Page',
                    ],
                ],
            ], 200),
        ]);

        $result = $this->instagramService->fetchUserPages('long_lived_token_123');

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(2, $result['data']);
        $this->assertEquals('page_123', $result['data'][0]['id']);
        $this->assertEquals('Test Page', $result['data'][0]['name']);

        Http::assertSent(function ($request) {
            $url = $request->url();
            return str_contains($url, '/me/accounts') &&
                   str_contains($url, 'access_token=long_lived_token_123') &&
                   str_contains($url, 'fields=id%2Cname%2Cinstagram_business_account');
        });
    }

    public function test_find_instagram_account_returns_account_when_found(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'username' => 'test_instagram',
                'name' => 'Test Instagram Account',
                'id' => 'ig_business_123',
            ], 200),
        ]);

        $pages = [
            'data' => [
                [
                    'id' => 'page_123',
                    'name' => 'Test Page',
                    'instagram_business_account' => [
                        'id' => 'ig_business_123',
                    ],
                ],
            ],
        ];

        $result = $this->instagramService->findInstagramAccount($pages, 'access_token_123');

        $this->assertIsArray($result);
        $this->assertEquals('ig_business_123', $result['instagram_business_id']);
        $this->assertEquals('test_instagram', $result['username']);
        $this->assertEquals('Test Instagram Account', $result['name']);
        $this->assertEquals('page_123', $result['page_id']);
        $this->assertEquals('Test Page', $result['page_name']);

        Http::assertSent(function ($request) {
            $url = $request->url();
            return str_contains($url, '/ig_business_123') &&
                   str_contains($url, 'access_token=access_token_123') &&
                   str_contains($url, 'fields=username%2Cname');
        });
    }

    public function test_find_instagram_account_returns_null_when_no_instagram_account(): void
    {
        $pages = [
            'data' => [
                [
                    'id' => 'page_123',
                    'name' => 'Test Page',
                    // No instagram_business_account field
                ],
            ],
        ];

        $result = $this->instagramService->findInstagramAccount($pages, 'access_token_123');

        $this->assertNull($result);
    }

    public function test_find_instagram_account_returns_null_when_pages_data_missing(): void
    {
        $pages = [];

        $result = $this->instagramService->findInstagramAccount($pages, 'access_token_123');

        $this->assertNull($result);
    }

    public function test_find_instagram_account_returns_null_when_pages_data_not_array(): void
    {
        $pages = [
            'data' => 'not_an_array',
        ];

        $result = $this->instagramService->findInstagramAccount($pages, 'access_token_123');

        $this->assertNull($result);
    }

    public function test_find_instagram_account_returns_first_page_with_instagram_account(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'username' => 'first_instagram',
                'name' => 'First Instagram Account',
                'id' => 'ig_business_123',
            ], 200),
        ]);

        $pages = [
            'data' => [
                [
                    'id' => 'page_123',
                    'name' => 'First Page',
                    'instagram_business_account' => [
                        'id' => 'ig_business_123',
                    ],
                ],
                [
                    'id' => 'page_456',
                    'name' => 'Second Page',
                    'instagram_business_account' => [
                        'id' => 'ig_business_456',
                    ],
                ],
            ],
        ];

        $result = $this->instagramService->findInstagramAccount($pages, 'access_token_123');

        $this->assertIsArray($result);
        $this->assertEquals('ig_business_123', $result['instagram_business_id']);
        $this->assertEquals('first_instagram', $result['username']);
        $this->assertEquals('page_123', $result['page_id']);
    }

    public function test_find_instagram_account_handles_missing_username_gracefully(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => 'ig_business_123',
                // Missing username and name
            ], 200),
        ]);

        $pages = [
            'data' => [
                [
                    'id' => 'page_123',
                    'name' => 'Test Page',
                    'instagram_business_account' => [
                        'id' => 'ig_business_123',
                    ],
                ],
            ],
        ];

        $result = $this->instagramService->findInstagramAccount($pages, 'access_token_123');

        $this->assertIsArray($result);
        $this->assertEquals('ig_business_123', $result['instagram_business_id']);
        $this->assertEquals('', $result['username']);
        $this->assertEquals('', $result['name']);
        $this->assertEquals('page_123', $result['page_id']);
        $this->assertEquals('Test Page', $result['page_name']);
    }

    public function test_create_media_container_for_image_makes_correct_api_call(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => 'creation_id_123',
            ], 200),
        ]);

        $result = $this->instagramService->createMediaContainer(
            'ig_user_123',
            'access_token_123',
            'https://example.com/image.jpg',
            'Test caption',
            'IMAGE'
        );

        $this->assertEquals('creation_id_123', $result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/ig_user_123/media') &&
                   $request->method() === 'POST' &&
                   $request['image_url'] === 'https://example.com/image.jpg' &&
                   $request['caption'] === 'Test caption' &&
                   $request['access_token'] === 'access_token_123';
        });
    }

    public function test_create_media_container_for_video_uses_video_url_parameter(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => 'creation_id_456',
            ], 200),
        ]);

        $result = $this->instagramService->createMediaContainer(
            'ig_user_123',
            'access_token_123',
            'https://example.com/video.mp4',
            'Video caption',
            'VIDEO'
        );

        $this->assertEquals('creation_id_456', $result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/ig_user_123/media') &&
                   $request->method() === 'POST' &&
                   $request['video_url'] === 'https://example.com/video.mp4' &&
                   $request['caption'] === 'Video caption' &&
                   $request['access_token'] === 'access_token_123';
        });
    }

    public function test_create_media_container_for_reel_uses_video_url_parameter(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => 'creation_id_789',
            ], 200),
        ]);

        $result = $this->instagramService->createMediaContainer(
            'ig_user_123',
            'access_token_123',
            'https://example.com/reel.mp4',
            'Reel caption',
            'REEL'
        );

        $this->assertEquals('creation_id_789', $result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/ig_user_123/media') &&
                   $request['video_url'] === 'https://example.com/reel.mp4';
        });
    }

    public function test_create_media_container_throws_exception_on_rate_limit(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([], 429, ['retry-after' => '120']),
        ]);

        $this->expectException(\App\Exceptions\RateLimitException::class);
        $this->expectExceptionMessage('Instagram API rate limit exceeded');

        try {
            $this->instagramService->createMediaContainer(
                'ig_user_123',
                'access_token_123',
                'https://example.com/image.jpg',
                'Test caption',
                'IMAGE'
            );
        } catch (\App\Exceptions\RateLimitException $e) {
            $this->assertEquals(120, $e->getRetryAfter());
            throw $e;
        }
    }

    public function test_create_media_container_uses_default_retry_after_when_header_missing(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([], 429),
        ]);

        $this->expectException(\App\Exceptions\RateLimitException::class);

        try {
            $this->instagramService->createMediaContainer(
                'ig_user_123',
                'access_token_123',
                'https://example.com/image.jpg',
                'Test caption',
                'IMAGE'
            );
        } catch (\App\Exceptions\RateLimitException $e) {
            $this->assertEquals(60, $e->getRetryAfter());
            throw $e;
        }
    }

    public function test_create_media_container_throws_exception_when_id_missing(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => 'Something went wrong',
            ], 200),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Failed to create media container');

        $this->instagramService->createMediaContainer(
            'ig_user_123',
            'access_token_123',
            'https://example.com/image.jpg',
            'Test caption',
            'IMAGE'
        );
    }

    public function test_publish_media_container_makes_correct_api_call(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => 'instagram_media_id_123',
            ], 200),
        ]);

        $result = $this->instagramService->publishMediaContainer(
            'ig_user_123',
            'access_token_123',
            'creation_id_123'
        );

        $this->assertEquals('instagram_media_id_123', $result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/ig_user_123/media_publish') &&
                   $request->method() === 'POST' &&
                   $request['creation_id'] === 'creation_id_123' &&
                   $request['access_token'] === 'access_token_123';
        });
    }

    public function test_publish_media_container_throws_exception_on_rate_limit(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([], 429, ['retry-after' => '90']),
        ]);

        $this->expectException(\App\Exceptions\RateLimitException::class);
        $this->expectExceptionMessage('Instagram API rate limit exceeded');

        try {
            $this->instagramService->publishMediaContainer(
                'ig_user_123',
                'access_token_123',
                'creation_id_123'
            );
        } catch (\App\Exceptions\RateLimitException $e) {
            $this->assertEquals(90, $e->getRetryAfter());
            throw $e;
        }
    }

    public function test_publish_media_container_uses_default_retry_after_when_header_missing(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([], 429),
        ]);

        $this->expectException(\App\Exceptions\RateLimitException::class);

        try {
            $this->instagramService->publishMediaContainer(
                'ig_user_123',
                'access_token_123',
                'creation_id_123'
            );
        } catch (\App\Exceptions\RateLimitException $e) {
            $this->assertEquals(60, $e->getRetryAfter());
            throw $e;
        }
    }

    public function test_publish_media_container_throws_exception_when_id_missing(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => 'Publishing failed',
            ], 200),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Failed to publish media container');

        $this->instagramService->publishMediaContainer(
            'ig_user_123',
            'access_token_123',
            'creation_id_123'
        );
    }
}
