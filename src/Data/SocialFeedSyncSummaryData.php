<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Data;

/**
 * What a sync of one or more connections achieved. A failed connection still counts toward {@see $failed} even when
 * others succeeded, so a caller can report the run as unsuccessful.
 */
final readonly class SocialFeedSyncSummaryData
{
    public function __construct(
        public int $items = 0,
        public int $succeeded = 0,
        public int $failed = 0,
        public int $skipped = 0,
    ) {}

    public function hasFailures(): bool
    {
        return $this->failed > 0;
    }
}
