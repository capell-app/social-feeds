<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Models\SocialFeedItem;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Keeps a saved post at the top of the feed, ahead of newer posts.
 *
 * @method static SocialFeedItem run(SocialFeedItem $item, bool $pinned = true)
 */
final class PinSocialFeedItemAction
{
    use AsFake;
    use AsObject;

    public function handle(SocialFeedItem $item, bool $pinned = true): SocialFeedItem
    {
        $item->forceFill(['pinned_at' => $pinned ? ($item->pinned_at ?? now()) : null])->save();

        InvalidateSocialFeedRenderCacheAction::run($item->connection?->site_id);

        return $item;
    }
}
