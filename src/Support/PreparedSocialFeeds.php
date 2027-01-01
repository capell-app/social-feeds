<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Support;

use Capell\SocialFeeds\Data\SocialFeedRenderData;
use Capell\SocialFeeds\Data\SocialFeedWidgetConfigData;

/** The posts of the feed blocks of the page that is about to be drawn. A public view may not read the database. */
final class PreparedSocialFeeds
{
    /** @var array<string, SocialFeedRenderData> */
    private array $feeds = [];

    public function put(SocialFeedRenderData $feed): void
    {
        $this->feeds[serialize($feed->config)] = $feed;
    }

    public function get(SocialFeedWidgetConfigData $config): ?SocialFeedRenderData
    {
        return $this->feeds[serialize($config)] ?? null;
    }
}
