<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Policies;

final class SocialFeedConnectionPolicy extends AbstractSocialFeedsResourcePolicy
{
    protected static function subject(): string
    {
        return 'SocialFeedConnection';
    }
}
