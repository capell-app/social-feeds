<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers\Drivers;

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
use Throwable;

/**
 * Reads a channel's latest uploads through the YouTube Data API. The connection holds an API key and the channel's
 * ID, which starts with UC; the uploads playlist ID is that ID with its first two letters changed to UU.
 */
final class YouTubeFeedProvider implements SocialFeedProvider
{
    private const string ENDPOINT = 'https://www.googleapis.com/youtube/v3/playlistItems';

    public function __construct(private readonly ?SocialFeedJsonClient $client = null) {}

    #[Override]
    public function key(): string
    {
        return 'youtube';
    }

    #[Override]
    public function label(): string
    {
        return 'YouTube';
    }

    #[Override]
    public function authStrategy(): SocialAuthStrategy
    {
        return SocialAuthStrategy::ApiKey;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function credentialSchema(): array
    {
        return [
            'api_key' => [
                'type' => 'password',
                'required' => true,
            ],
            'channel_id' => [
                'type' => 'text',
                'required' => true,
            ],
        ];
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    #[Override]
    public function fetch(SocialFeedConnection $connection, int $limit): array
    {
        $credentials = $connection->credentials ?? [];
        $rawKey = Arr::get($credentials, 'api_key', '');
        $rawChannel = Arr::get($credentials, 'channel_id', '');
        $apiKey = trim(is_string($rawKey) ? $rawKey : '');
        $channelId = trim(is_string($rawChannel) ? $rawChannel : '');

        throw_if($apiKey === '', InvalidArgumentException::class, __('capell-social-feeds::package.errors.api_key_required'));
        throw_unless(preg_match('/^UC[\w-]{10,}$/', $channelId) === 1, InvalidArgumentException::class, __('capell-social-feeds::package.errors.channel_id_invalid'));

        try {
            // The key travels in a header, so it never appears in a request address or an error message.
            $response = ($this->client ?? new SocialFeedJsonClient)->get(
                self::ENDPOINT,
                ['part' => 'snippet', 'playlistId' => 'UU' . substr($channelId, 2), 'maxResults' => max(1, min(50, $limit))],
                ['x-goog-api-key' => $apiKey],
            );
        } catch (SocialFeedRequestException $exception) {
            // A key that is invalid, expired or blocked needs replacing. A spent quota or a missing channel does not.
            if (in_array($exception->reason, ['keyInvalid', 'keyExpired', 'ipRefererBlocked', 'accessNotConfigured'], true) || $exception->status === 401) {
                throw new SocialFeedReconnectRequiredException(__('capell-social-feeds::package.errors.credentials_rejected'), previous: $exception);
            }

            throw $exception;
        }

        $posts = [];

        foreach (Arr::wrap($response['items'] ?? []) as $item) {
            $snippet = is_array($item) && is_array($item['snippet'] ?? null) ? $item['snippet'] : null;
            $videoId = is_array($snippet['resourceId'] ?? null) ? ($snippet['resourceId']['videoId'] ?? null) : null;

            if ($snippet === null || ! is_string($videoId) || $videoId === '') {
                continue;
            }

            $thumbnails = is_array($snippet['thumbnails'] ?? null) ? $snippet['thumbnails'] : [];
            $thumbnail = null;

            foreach (['high', 'medium', 'default'] as $size) {
                if (is_array($thumbnails[$size] ?? null) && is_string($thumbnails[$size]['url'] ?? null)) {
                    $thumbnail = $thumbnails[$size]['url'];
                    break;
                }
            }

            $posts[] = new SocialFeedPostData(
                externalId: $videoId,
                type: SocialFeedItemType::Video,
                text: is_string($snippet['title'] ?? null) ? $snippet['title'] : null,
                permalink: 'https://www.youtube.com/watch?v=' . rawurlencode($videoId),
                mediaUrl: $thumbnail,
                thumbnailUrl: $thumbnail,
                authorName: is_string($snippet['channelTitle'] ?? null) ? $snippet['channelTitle'] : null,
                publishedAt: $this->date($snippet['publishedAt'] ?? null),
                raw: ['source' => 'youtube'],
            );
        }

        return array_slice($posts, 0, $limit);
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
