<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Data\SocialFeedRenderData;
use Capell\SocialFeeds\Data\SocialFeedRenderItemData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Support\SocialFeedBlockedWords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @phpstan-type CachedItem array{provider: string, type: string, text: string|null, permalink: string|null, mediaUrl: string|null, thumbnailUrl: string|null, authorName: string|null, authorAvatarUrl: string|null, publishedAt: string|null}
 *
 * @method static SocialFeedRenderData run(SocialFeedWidgetConfigData $config)
 */
final class FetchSocialFeedRenderDataAction
{
    use AsFake;
    use AsObject;

    public function handle(SocialFeedWidgetConfigData $config): SocialFeedRenderData
    {
        $ttlSeconds = $this->renderCacheTtlSeconds();

        if ($ttlSeconds <= 0) {
            return new SocialFeedRenderData($config, $this->fetch($config));
        }

        // Plain arrays, not the posts themselves: Laravel's default cache setting cannot read an object back.
        /** @var list<CachedItem> $items */
        $items = Cache::remember(
            $this->cacheKey($config),
            $ttlSeconds,
            fn (): array => array_map(self::itemToCache(...), $this->fetch($config)),
        );

        return new SocialFeedRenderData($config, array_map(self::itemFromCache(...), $items));
    }

    /** @return CachedItem */
    private static function itemToCache(SocialFeedRenderItemData $item): array
    {
        return [
            'provider' => $item->provider,
            'type' => $item->type,
            'text' => $item->text,
            'permalink' => $item->permalink,
            'mediaUrl' => $item->mediaUrl,
            'thumbnailUrl' => $item->thumbnailUrl,
            'authorName' => $item->authorName,
            'authorAvatarUrl' => $item->authorAvatarUrl,
            'publishedAt' => $item->publishedAt?->toIso8601String(),
        ];
    }

    /** @param  CachedItem  $item */
    private static function itemFromCache(array $item): SocialFeedRenderItemData
    {
        return new SocialFeedRenderItemData(
            provider: $item['provider'],
            type: $item['type'],
            text: $item['text'],
            permalink: $item['permalink'],
            mediaUrl: $item['mediaUrl'],
            thumbnailUrl: $item['thumbnailUrl'],
            authorName: $item['authorName'],
            authorAvatarUrl: $item['authorAvatarUrl'],
            publishedAt: $item['publishedAt'] === null ? null : CarbonImmutable::parse($item['publishedAt'])->setTimezone(config()->string('app.timezone')),
        );
    }

    /**
     * @return list<mixed>|null
     */
    private static function decodeWords(mixed $stored): ?array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        return is_array($decoded) ? array_values($decoded) : null;
    }

    /** @return list<SocialFeedRenderItemData> */
    private function fetch(SocialFeedWidgetConfigData $config): array
    {
        $item = new SocialFeedItem;
        $connection = new SocialFeedConnection;

        return array_values(SocialFeedItem::query()
            ->select([
                'id',
                'connection_id',
                'provider',
                'type',
                'text',
                'permalink',
                'media_url',
                'thumbnail_url',
                'author_name',
                'author_avatar_url',
                'published_at',
                'pinned_at',
            ])
            // Read the connection's blocked words in the same query rather than loading each connection afterwards.
            ->addSelect(['blocked_words' => SocialFeedConnection::query()->select('blocked_words')->whereColumn($connection->qualifyColumn('id'), $item->qualifyColumn('connection_id'))->limit(1)])
            ->whereNull('hidden_at')
            ->whereHas('connection', static fn (Builder $query): Builder => $query->where('site_id', $config->siteId))
            ->when($config->connectionId !== null, static fn (Builder $query): Builder => $query->where('connection_id', $config->connectionId))
            ->when($config->provider !== null, static fn (Builder $query): Builder => $query->where('provider', $config->provider))
            ->orderByRaw('pinned_at IS NULL')
            ->orderByDesc('pinned_at')
            ->latest('published_at')
            ->latest('id')
            // Blocked words belong to each connection, so they are applied here and the query is read in chunks
            // until enough posts remain, instead of fetching a fixed number that filtering could leave short.
            ->lazy(100)
            ->reject(static fn (SocialFeedItem $item): bool => SocialFeedBlockedWords::matches($item->text, self::decodeWords($item->getAttribute('blocked_words'))))
            ->take($config->limit)
            ->map(static fn (SocialFeedItem $item): SocialFeedRenderItemData => new SocialFeedRenderItemData(
                provider: $item->provider,
                type: $item->type,
                text: $item->text,
                permalink: $item->permalink,
                mediaUrl: $item->media_url,
                thumbnailUrl: $item->thumbnail_url,
                authorName: $item->author_name,
                authorAvatarUrl: $item->author_avatar_url,
                publishedAt: $item->published_at,
            ))
            ->values()
            ->all());
    }

    private function renderCacheTtlSeconds(): int
    {
        $ttlSeconds = config('capell-social-feeds.render_cache_ttl_seconds', 60);

        return is_numeric($ttlSeconds) ? max(0, (int) $ttlSeconds) : 60;
    }

    private function cacheKey(SocialFeedWidgetConfigData $config): string
    {
        return 'capell-social-feeds.render-items.' . hash('sha256', json_encode([
            'revision' => Cache::get(InvalidateSocialFeedRenderCacheAction::revisionKey($config->siteId)),
            'site_id' => $config->siteId,
            'connection_id' => $config->connectionId,
            'provider' => $config->provider,
            'layout' => $config->layout->value,
            'limit' => $config->limit,
            'page_size' => $config->pageSize,
            'columns' => $config->columns,
            'show_caption' => $config->showCaption,
            'show_author' => $config->showAuthor,
            'show_date' => $config->showDate,
            'show_media' => $config->showMedia,
            'autoplay' => $config->autoplay,
            'transition_ms' => $config->transitionMs,
            'aspect_ratio' => $config->aspectRatio,
            'media_alt_strategy' => $config->mediaAltStrategy,
            'empty_state' => $config->emptyState,
        ], JSON_THROW_ON_ERROR));
    }
}
