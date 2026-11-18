<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers\Drivers;

use Capell\SocialFeeds\Contracts\RefreshesSocialFeedCredentials;
use Capell\SocialFeeds\Contracts\SocialFeedProvider;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Enums\SocialAuthStrategy;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Exceptions\SocialFeedReconnectRequiredException;
use Capell\SocialFeeds\Exceptions\SocialFeedRequestException;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Support\SocialFeedJsonClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Override;
use RuntimeException;
use Throwable;

/**
 * Reads an Instagram professional account's media through the Instagram API. The connection holds a long-lived
 * access token. Those tokens last 60 days and can be exchanged for a fresh one while still valid, so a sync
 * renews the token before it expires and asks an editor to reconnect only when Instagram refuses it.
 */
final class InstagramFeedProvider implements RefreshesSocialFeedCredentials, SocialFeedProvider
{
    private const string MEDIA_ENDPOINT = 'https://graph.instagram.com/me/media';

    private const string REFRESH_ENDPOINT = 'https://graph.instagram.com/refresh_access_token';

    public function __construct(private readonly ?SocialFeedJsonClient $client = null) {}

    #[Override]
    public function key(): string
    {
        return 'instagram';
    }

    #[Override]
    public function label(): string
    {
        return 'Instagram';
    }

    #[Override]
    public function authStrategy(): SocialAuthStrategy
    {
        return SocialAuthStrategy::OAuth2;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function credentialSchema(): array
    {
        return [
            'access_token' => [
                'type' => 'password',
                'required' => true,
            ],
        ];
    }

    #[Override]
    public function credentialsExpireAt(SocialFeedConnection $connection): ?CarbonImmutable
    {
        $expiresAt = Arr::get($connection->credentials ?? [], 'expires_at');

        if (! is_string($expiresAt) || $expiresAt === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($expiresAt);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function refreshCredentials(SocialFeedConnection $connection): array
    {
        $credentials = $connection->credentials ?? [];
        $token = $this->token($credentials);

        try {
            $response = $this->client()->get(self::REFRESH_ENDPOINT, [
                'grant_type' => 'ig_refresh_token',
                'access_token' => $token,
            ]);
        } catch (SocialFeedRequestException $exception) {
            $this->rethrowRejected($exception);
        }

        $refreshed = $response['access_token'] ?? null;
        $lifetime = $response['expires_in'] ?? null;

        throw_unless(is_string($refreshed) && $refreshed !== '' && is_numeric($lifetime), RuntimeException::class, __('capell-social-feeds::package.errors.refresh_failed'));

        return [
            ...$credentials,
            'access_token' => $refreshed,
            'expires_at' => CarbonImmutable::now()->addSeconds((int) $lifetime)->toIso8601String(),
        ];
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    #[Override]
    public function fetch(SocialFeedConnection $connection, int $limit): array
    {
        try {
            $response = $this->client()->get(self::MEDIA_ENDPOINT, [
                'fields' => 'id,caption,media_type,media_url,permalink,thumbnail_url,timestamp,username',
                'limit' => max(1, min(100, $limit)),
                'access_token' => $this->token($connection->credentials ?? []),
            ]);
        } catch (SocialFeedRequestException $exception) {
            $this->rethrowRejected($exception);
        }

        $posts = [];

        foreach (Arr::wrap($response['data'] ?? []) as $media) {
            if (! is_array($media) || ! is_string($media['id'] ?? null) || $media['id'] === '') {
                continue;
            }

            $video = ($media['media_type'] ?? null) === 'VIDEO';
            $thumbnail = is_string($media['thumbnail_url'] ?? null) ? $media['thumbnail_url'] : null;
            $image = $video ? $thumbnail : (is_string($media['media_url'] ?? null) ? $media['media_url'] : null);

            $posts[] = new SocialFeedPostData(
                externalId: $media['id'],
                type: $video ? SocialFeedItemType::Video : ($image !== null ? SocialFeedItemType::Image : SocialFeedItemType::Text),
                text: is_string($media['caption'] ?? null) ? $media['caption'] : null,
                permalink: is_string($media['permalink'] ?? null) ? $media['permalink'] : null,
                mediaUrl: $image,
                thumbnailUrl: $thumbnail ?? $image,
                authorName: is_string($media['username'] ?? null) ? $media['username'] : null,
                publishedAt: $this->date($media['timestamp'] ?? null),
                raw: ['source' => 'instagram', 'media_type' => is_string($media['media_type'] ?? null) ? $media['media_type'] : null],
            );
        }

        return array_slice($posts, 0, $limit);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function token(array $credentials): string
    {
        $rawToken = Arr::get($credentials, 'access_token', '');
        $token = trim(is_string($rawToken) ? $rawToken : '');
        throw_if($token === '', InvalidArgumentException::class, __('capell-social-feeds::package.errors.access_token_required'));

        return $token;
    }

    /**
     * Instagram answers an expired, revoked or malformed token with error code 190 (or 102 for an ended session).
     * Throttling and outages use other codes and are left to the next scheduled retry.
     */
    private function rethrowRejected(SocialFeedRequestException $exception): never
    {
        if ($exception->status === 401 || in_array($exception->providerCode, [190, 102], true)) {
            throw new SocialFeedReconnectRequiredException(__('capell-social-feeds::package.errors.credentials_rejected'), previous: $exception);
        }

        throw $exception;
    }

    private function client(): SocialFeedJsonClient
    {
        return $this->client ?? new SocialFeedJsonClient;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
