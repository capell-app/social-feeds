<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Enums;

enum SocialFeedSyncOutcome: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
