<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Support\SocialFeedUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class UpsertSocialFeedItemsAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  array<int, SocialFeedPostData>  $posts
     */
    public function handle(SocialFeedConnection $connection, array $posts): int
    {
        $now = now();
        $rows = array_map(
            fn (SocialFeedPostData $post): array => [
                'connection_id' => $connection->getKey(),
                'provider' => $connection->provider,
                'external_id' => $post->externalId,
                'type' => $post->type->value,
                'text' => $post->text,
                'permalink' => SocialFeedUrl::safe($post->permalink),
                'media_url' => SocialFeedUrl::safe($post->mediaUrl),
                'thumbnail_url' => SocialFeedUrl::safe($post->thumbnailUrl),
                'author_name' => $post->authorName,
                'author_avatar_url' => SocialFeedUrl::safe($post->authorAvatarUrl),
                'raw' => $post->raw === [] ? null : json_encode($post->raw, JSON_THROW_ON_ERROR),
                'published_at' => $post->publishedAt,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $posts,
        );

        if ($rows === []) {
            return 0;
        }

        // A feed can name one post twice, and one statement may write a row only once.
        $rows = array_values(array_column($rows, null, 'external_id'));
        $changed = $this->changesThePage($connection, $posts);

        SocialFeedItem::query()->upsert(
            $rows,
            ['connection_id', 'external_id'],
            ['type', 'text', 'permalink', 'media_url', 'thumbnail_url', 'author_name', 'author_avatar_url', 'raw', 'published_at', 'updated_at'],
        );

        $this->prune($connection);

        // Clearing makes every page of the site again, so an hourly fetch that brings nothing new leaves them alone.
        if ($changed) {
            InvalidateSocialFeedRenderCacheAction::run($connection->site_id);
            // A render racing the transaction can repopulate from the old committed rows.
            $connection->getConnection()->afterCommit(static fn () => InvalidateSocialFeedRenderCacheAction::run($connection->site_id));
        }

        return count($rows);
    }

    /**
     * Whether a visitor would see a difference: a post that is new, or one with other words, another link, author or
     * date. Networks give a picture a new address on every fetch, so only a picture that came or went counts.
     *
     * @param  array<int, SocialFeedPostData>  $posts
     */
    private function changesThePage(SocialFeedConnection $connection, array $posts): bool
    {
        $saved = $connection->items()
            ->whereIn('external_id', array_map(static fn (SocialFeedPostData $post): string => $post->externalId, $posts))
            ->get()
            ->keyBy('external_id');

        return array_any($posts, static function (SocialFeedPostData $post) use ($saved): bool {
            $item = $saved->get($post->externalId);

            return ! $item instanceof SocialFeedItem
                || $item->text !== $post->text
                || $item->permalink !== SocialFeedUrl::safe($post->permalink)
                || $item->author_name !== $post->authorName
                || $item->published_at?->getTimestamp() !== $post->publishedAt?->getTimestamp()
                || ($item->media_url === null) !== (SocialFeedUrl::safe($post->mediaUrl) === null);
        });
    }

    private function prune(SocialFeedConnection $connection): void
    {
        $retentionItems = max(1, (int) config('capell-social-feeds.retention_items', 200));

        /** @var Collection<int, int> $keptIds */
        $keptIds = $connection->items()
            ->latest('published_at')
            ->latest('id')
            ->limit($retentionItems)
            ->pluck('id');

        $connection->items()
            ->when($keptIds->isNotEmpty(), static fn (Builder $query): Builder => $query->whereNotIn('id', $keptIds->all()))
            // A pinned post stays first in the feed until someone unpins it, however old it gets.
            ->whereNull('pinned_at')
            ->delete();
    }
}
