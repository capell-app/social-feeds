<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers\Drivers;

use Capell\SocialFeeds\Contracts\SocialFeedProvider;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Enums\SocialAuthStrategy;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Support\SocialFeedJsonClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Override;
use Throwable;

/**
 * Reads one account's public posts from the Bluesky public API. Public posts need no sign-in, so the connection
 * holds only the account's handle.
 */
final class BlueskyFeedProvider implements SocialFeedProvider
{
    private const string ENDPOINT = 'https://public.api.bsky.app/xrpc/app.bsky.feed.getAuthorFeed';

    public function __construct(private readonly ?SocialFeedJsonClient $client = null) {}

    #[Override]
    public function key(): string
    {
        return 'bluesky';
    }

    #[Override]
    public function label(): string
    {
        return 'Bluesky';
    }

    #[Override]
    public function authStrategy(): SocialAuthStrategy
    {
        return SocialAuthStrategy::None;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function credentialSchema(): array
    {
        return [
            'handle' => [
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
        $rawHandle = Arr::get($connection->credentials ?? [], 'handle', '');
        $handle = ltrim(trim(is_string($rawHandle) ? $rawHandle : ''), '@');
        throw_if($handle === '', InvalidArgumentException::class, __('capell-social-feeds::package.errors.handle_required'));

        $client = $this->client ?? new SocialFeedJsonClient;
        $response = $client->get(self::ENDPOINT, [
            'actor' => $handle,
            'limit' => max(1, min(100, $limit)),
            'filter' => 'posts_no_replies',
        ]);

        $posts = [];

        foreach (Arr::wrap($response['feed'] ?? []) as $entry) {
            // A repost is someone else's post that appears in this account's feed.
            if (! is_array($entry) || isset($entry['reason']) || ! is_array($entry['post'] ?? null)) {
                continue;
            }

            $post = $this->post($entry['post']);

            if ($post instanceof SocialFeedPostData) {
                $posts[] = $post;
            }
        }

        return array_slice($posts, 0, $limit);
    }

    /**
     * @param  array<array-key, mixed>  $post
     */
    private function post(array $post): ?SocialFeedPostData
    {
        $uri = $post['uri'] ?? null;
        $author = is_array($post['author'] ?? null) ? $post['author'] : [];
        $record = is_array($post['record'] ?? null) ? $post['record'] : [];
        $handle = is_string($author['handle'] ?? null) ? $author['handle'] : null;

        if (! is_string($uri) || $uri === '') {
            return null;
        }

        $image = $this->firstImage($post['embed'] ?? null);
        $key = basename($uri);

        return new SocialFeedPostData(
            externalId: $uri,
            type: $image !== null ? SocialFeedItemType::Image : SocialFeedItemType::Text,
            text: is_string($record['text'] ?? null) ? $record['text'] : null,
            permalink: $handle !== null && $key !== '' ? sprintf('https://bsky.app/profile/%s/post/%s', $handle, $key) : null,
            mediaUrl: $image['fullsize'] ?? null,
            thumbnailUrl: $image['thumb'] ?? null,
            authorName: is_string($author['displayName'] ?? null) && $author['displayName'] !== '' ? $author['displayName'] : $handle,
            authorAvatarUrl: is_string($author['avatar'] ?? null) ? $author['avatar'] : null,
            publishedAt: $this->date($record['createdAt'] ?? $post['indexedAt'] ?? null),
            raw: ['source' => 'bluesky'],
        );
    }

    /**
     * @return array{fullsize: ?string, thumb: ?string}|null
     */
    private function firstImage(mixed $embed): ?array
    {
        if (! is_array($embed)) {
            return null;
        }

        $media = $embed['media'] ?? null;
        $images = $embed['images'] ?? (is_array($media) ? ($media['images'] ?? null) : null);
        $first = is_array($images) ? Arr::first($images, static fn (mixed $image): bool => is_array($image)) : null;

        if (! is_array($first)) {
            return null;
        }

        return [
            'fullsize' => is_string($first['fullsize'] ?? null) ? $first['fullsize'] : null,
            'thumb' => is_string($first['thumb'] ?? null) ? $first['thumb'] : null,
        ];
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
