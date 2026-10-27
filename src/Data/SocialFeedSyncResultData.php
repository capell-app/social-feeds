<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Data;

use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;

final readonly class SocialFeedSyncResultData
{
    public function __construct(
        public SocialFeedSyncOutcome $outcome,
        public int $count = 0,
    ) {}
}
