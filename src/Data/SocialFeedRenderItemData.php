<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Data;

use Capell\SocialFeeds\Support\SocialFeedUrl;
use Carbon\CarbonImmutable;

final readonly class SocialFeedRenderItemData
{
    public ?string $permalink;

    public ?string $mediaUrl;

    public ?string $thumbnailUrl;

    public ?string $authorAvatarUrl;

    public function __construct(
        public string $provider,
        public string $type,
        public ?string $text,
        ?string $permalink,
        ?string $mediaUrl,
        ?string $thumbnailUrl,
        public ?string $authorName,
        ?string $authorAvatarUrl,
        public ?CarbonImmutable $publishedAt,
    ) {
        $this->permalink = SocialFeedUrl::safe($permalink);
        $this->mediaUrl = SocialFeedUrl::safe($mediaUrl);
        $this->thumbnailUrl = SocialFeedUrl::safe($thumbnailUrl);
        $this->authorAvatarUrl = SocialFeedUrl::safe($authorAvatarUrl);
    }
}
