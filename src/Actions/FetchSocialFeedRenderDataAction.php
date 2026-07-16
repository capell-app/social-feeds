<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Data\SocialFeedRenderData;
use Capell\SocialFeeds\Data\SocialFeedRenderItemData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static SocialFeedRenderData run(SocialFeedWidgetConfigData $config) */
final class FetchSocialFeedRenderDataAction
{
    use AsFake;
    use AsObject;

    public function handle(SocialFeedWidgetConfigData $config): SocialFeedRenderData
    {
        $ttlSeconds = $this->renderCacheTtlSeconds();

        if ($ttlSeconds <= 0) {
            return $this->fetch($config);
        }

        return Cache::remember(
            $this->cacheKey($config),
            $ttlSeconds,
            fn (): SocialFeedRenderData => $this->fetch($config),
        );
    }

    private function fetch(SocialFeedWidgetConfigData $config): SocialFeedRenderData
    {
        $items = SocialFeedItem::query()
            ->select([
                'provider',
                'type',
                'text',
                'permalink',
                'media_url',
                'thumbnail_url',
                'author_name',
                'author_avatar_url',
                'published_at',
            ])
            ->whereHas('connection', static fn (Builder $query): Builder => $query->where('site_id', $config->siteId))
            ->when($config->connectionId !== null, static fn (Builder $query): Builder => $query->where('connection_id', $config->connectionId))
            ->when($config->provider !== null, static fn (Builder $query): Builder => $query->where('provider', $config->provider))
            ->latest('published_at')
            ->latest('id')
            ->limit($config->limit)
            ->get()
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
            ->all();

        return new SocialFeedRenderData($config, $items);
    }

    private function renderCacheTtlSeconds(): int
    {
        $ttlSeconds = config('capell-social-feeds.render_cache_ttl_seconds', 60);

        return is_numeric($ttlSeconds) ? max(0, (int) $ttlSeconds) : 60;
    }

    private function cacheKey(SocialFeedWidgetConfigData $config): string
    {
        return 'capell-social-feeds.render.' . hash('sha256', json_encode([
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
