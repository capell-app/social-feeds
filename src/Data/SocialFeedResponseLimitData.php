<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Data;

final class SocialFeedResponseLimitData
{
    public int $receivedBytes = 0;

    public bool $exceeded = false;

    public function __construct(public readonly int $maxBytes) {}
}
