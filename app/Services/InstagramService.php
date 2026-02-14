<?php

namespace App\Services;

use App\Exceptions\RateLimitException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InstagramService
{
    private string $baseUrl;
    private string $appId;
    private string $appSecret;
    private string $redirectUri;

    public function __construct()
    {
        $this->baseUrl = config('instagram.api_base_url') . '/' . config('instagram.api_version');
        $this->appId = config('instagram.app_id');
        $this->appSecret = config('instagram.app_secret');
        $this->redirectUri = config('instagram.redirect_uri');
    }

    /**
     * Exchange authorization code for short-lived access token
     *
     * @param string $code Authorization code from OAuth callback
     * @return array Response containing access_token and token_type
     */
    public function exchangeCodeForToken(string $code): array
    {
        $response = Http::get("{$this->baseUrl}/oauth/access_token", [
            'client_id' => $this->appId,
            'client_secret' => $this->appSecret,
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
        ]);

        return $response->json();
    }

    /**
     * Exchange short-lived token for long-lived token (60 days)
     *
     * @param string $shortLivedToken Short-lived access token
     * @return array Response containing access_token and expires_in
     */
    public function exchangeForLongLivedToken(string $shortLivedToken): array
    {
        $response = Http::get("{$this->baseUrl}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->appId,
            'client_secret' => $this->appSecret,
            'fb_exchange_token' => $shortLivedToken,
        ]);

        return $response->json();
    }

    /**
     * Check if a token has expired
     *
     * @param Carbon $expiresAt Token expiration timestamp
     * @return bool True if token has expired
     */
    public function isTokenExpired(Carbon $expiresAt): bool
    {
        return $expiresAt->isPast();
    }

    /**
     * Check if a token is expiring soon
     *
     * @param Carbon $expiresAt Token expiration timestamp
     * @param int $days Number of days threshold (default: 7)
     * @return bool True if token expires within the specified days
     */
    public function isTokenExpiringSoon(Carbon $expiresAt, int $days = 7): bool
    {
        return $expiresAt->isBefore(now()->addDays($days));
    }

    /**
     * Fetch user's Facebook Pages with Instagram Business Account information
     *
     * @param string $accessToken Long-lived access token
     * @return array Response containing pages data
     */
    public function fetchUserPages(string $accessToken): array
    {
        $response = Http::get("{$this->baseUrl}/me/accounts", [
            'access_token' => $accessToken,
            'fields' => 'id,name,instagram_business_account',
        ]);

        return $response->json();
    }

    /**
     * Find Instagram Business Account from Facebook Pages
     *
     * @param array $pages Array of Facebook Pages from fetchUserPages
     * @param string $accessToken Access token for additional API calls if needed
     * @return array|null Array with instagram_business_id, username, name, page_id, page_name or null if not found
     */
    public function findInstagramAccount(array $pages, string $accessToken): ?array
    {
        // Check if pages data exists
        if (!isset($pages['data']) || !is_array($pages['data'])) {
            return null;
        }

        // Filter pages to find those with instagram_business_account
        foreach ($pages['data'] as $page) {
            if (isset($page['instagram_business_account']['id'])) {
                $igBusinessId = $page['instagram_business_account']['id'];

                // Fetch Instagram account details (username and name)
                $igResponse = Http::get("{$this->baseUrl}/{$igBusinessId}", [
                    'access_token' => $accessToken,
                    'fields' => 'username,name',
                ]);

                $igData = $igResponse->json();

                return [
                    'instagram_business_id' => $igBusinessId,
                    'username' => $igData['username'] ?? '',
                    'name' => $igData['name'] ?? '',
                    'page_id' => $page['id'],
                    'page_name' => $page['name'],
                ];
            }
        }

        return null;
    }

    /**
     * Create a media container on Instagram
     *
     * @param string $igUserId Instagram Business Account ID
     * @param string $accessToken Access token for the account
     * @param string $mediaUrl Public URL to the media file
     * @param string $caption Post caption
     * @param string $mediaType Media type: IMAGE, VIDEO, or REEL
     * @return string Creation ID for the media container
     * @throws RateLimitException If rate limit is hit (HTTP 429)
     */
    public function createMediaContainer(
        string $igUserId,
        string $accessToken,
        string $mediaUrl,
        string $caption,
        string $mediaType
    ): string {
        // Determine the correct parameter name based on media type
        $mediaParam = $mediaType === 'IMAGE' ? 'image_url' : 'video_url';

        $response = Http::post("{$this->baseUrl}/{$igUserId}/media", [
            $mediaParam => $mediaUrl,
            'caption' => $caption,
            'access_token' => $accessToken,
        ]);

        // Handle rate limiting
        if ($response->status() === 429) {
            $retryAfterHeader = $response->header('retry-after');
            $retryAfter = $retryAfterHeader ? (int) $retryAfterHeader : 60;
            Log::warning('Instagram API rate limit hit', [
                'endpoint' => "{$igUserId}/media",
                'retry_after' => $retryAfter,
            ]);
            throw new RateLimitException(
                'Instagram API rate limit exceeded',
                $retryAfter
            );
        }

        $data = $response->json();

        return $data['id'] ?? throw new \Exception('Failed to create media container: ' . json_encode($data));
    }

    /**
     * Publish a media container to Instagram
     *
     * @param string $igUserId Instagram Business Account ID
     * @param string $accessToken Access token for the account
     * @param string $creationId Creation ID from createMediaContainer
     * @return string Instagram media ID of the published post
     * @throws RateLimitException If rate limit is hit (HTTP 429)
     */
    public function publishMediaContainer(
        string $igUserId,
        string $accessToken,
        string $creationId
    ): string {
        $response = Http::post("{$this->baseUrl}/{$igUserId}/media_publish", [
            'creation_id' => $creationId,
            'access_token' => $accessToken,
        ]);

        // Handle rate limiting
        if ($response->status() === 429) {
            $retryAfterHeader = $response->header('retry-after');
            $retryAfter = $retryAfterHeader ? (int) $retryAfterHeader : 60;
            Log::warning('Instagram API rate limit hit', [
                'endpoint' => "{$igUserId}/media_publish",
                'retry_after' => $retryAfter,
            ]);
            throw new RateLimitException(
                'Instagram API rate limit exceeded',
                $retryAfter
            );
        }

        $data = $response->json();

        return $data['id'] ?? throw new \Exception('Failed to publish media container: ' . json_encode($data));
    }
}
