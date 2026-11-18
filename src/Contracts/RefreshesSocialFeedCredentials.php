<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Contracts;

use Capell\SocialFeeds\Models\SocialFeedConnection;
use Carbon\CarbonImmutable;

/**
 * A provider whose access token expires and can be exchanged for a fresh one before it does.
 */
interface RefreshesSocialFeedCredentials
{
    /** When the saved token stops working, or null when that is not known yet. */
    public function credentialsExpireAt(SocialFeedConnection $connection): ?CarbonImmutable;

    /**
     * Exchange the saved token for a new one.
     *
     * @return array<string, mixed> The complete replacement credentials, including the new expiry.
     */
    public function refreshCredentials(SocialFeedConnection $connection): array;
}
