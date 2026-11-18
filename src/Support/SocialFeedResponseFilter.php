<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Support;

use Capell\SocialFeeds\Data\SocialFeedResponseLimitData;
use Override;
use php_user_filter;

/** Caps decoded bytes in the transport sink without throwing from a native stream callback. */
final class SocialFeedResponseFilter extends php_user_filter
{
    public const string NAME = 'capell.social-feed-response-limit';

    #[Override]
    public function filter(mixed $in, mixed $out, mixed &$consumed, bool $closing): int
    {
        if (! $this->params instanceof SocialFeedResponseLimitData) {
            return PSFS_ERR_FATAL;
        }

        while ($bucket = stream_bucket_make_writeable($in)) {
            $this->params->receivedBytes += $bucket->datalen;
            $consumed += $bucket->datalen;
            if ($this->params->receivedBytes > $this->params->maxBytes) {
                $this->params->exceeded = true;

                continue;
            }
            stream_bucket_append($out, $bucket);
        }

        return $this->params->exceeded ? PSFS_ERR_FATAL : PSFS_PASS_ON;
    }
}
