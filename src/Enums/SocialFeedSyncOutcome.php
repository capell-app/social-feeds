<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Enums;

enum SocialFeedSyncOutcome: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    /** The provider refused the saved credentials; an editor must reconnect the account. */
    case ReconnectRequired = 'reconnect_required';
    case Skipped = 'skipped';
}
