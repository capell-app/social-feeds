<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Models\SocialFeedItem;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Keeps a saved post off the page without deleting it, so a later sync does not bring it back.
 *
 * @method static SocialFeedItem run(SocialFeedItem $item, bool $hidden = true)
 */
final class HideSocialFeedItemAction
{
    use AsFake;
    use AsObject;

    public function handle(SocialFeedItem $item, bool $hidden = true): SocialFeedItem
    {
        $item->forceFill(['hidden_at' => $hidden ? ($item->hidden_at ?? now()) : null])->save();

        InvalidateSocialFeedRenderCacheAction::run($item->connection?->site_id);

        return $item;
    }
}
