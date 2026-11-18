<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers\Drivers;

use Capell\SocialFeeds\Contracts\SocialFeedProvider;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Enums\SocialAuthStrategy;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Override;

/**
 * A network with no public API this package can call. It reads an RSS or Atom address that the editor supplies, such
 * as one from a feed bridge, and never signs in to the network.
 */
abstract class AbstractConfiguredProvider implements SocialFeedProvider
{
    #[Override]
    public function authStrategy(): SocialAuthStrategy
    {
        return SocialAuthStrategy::None;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function credentialSchema(): array
    {
        return [
            'feed_url' => [
                'type' => 'url',
                'required' => true,
            ],
        ];
    }

    /**
     * @return array<int, SocialFeedPostData>
     */
    #[Override]
    public function fetch(SocialFeedConnection $connection, int $limit): array
    {
        return (new RssFeedProvider)->fetch($connection, $limit);
    }
}
