<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Contracts\SocialFeedProvider;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Support\SocialFeedProviderRegistry;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Renews access tokens that are close to expiring, so a connection does not lapse while the scheduled fetch is off.
 *
 * Renewal otherwise happens only inside a fetch. This runs the normal sync for each connection whose token is inside
 * its renewal window and for no other, so it fetches nothing for connections that are not about to expire, and a
 * refused token is flagged and alerted through the same path as a manual fetch.
 *
 * @method static int run()
 */
final class RenewExpiringSocialFeedCredentialsAction
{
    use AsFake;
    use AsObject;

    public function __construct(
        private readonly SocialFeedProviderRegistry $providers,
        private readonly RefreshSocialFeedCredentialsAction $refresh,
        private readonly SyncSocialFeedConnectionAction $sync,
    ) {}

    /**
     * @return int How many connections were due for renewal.
     */
    public function handle(): int
    {
        $due = 0;

        SocialFeedConnection::query()
            // One failed fetch marks a connection as Error. Its token still runs out, so it is tried again the next day.
            ->whereIn('status', [SocialFeedConnectionStatus::Connected, SocialFeedConnectionStatus::Error])
            ->orderBy('id')
            ->each(function (SocialFeedConnection $connection) use (&$due): void {
                $provider = $this->providers->get($connection->provider);

                if (! $provider instanceof SocialFeedProvider || $connection->needsReconnect() || ! $this->refresh->isDueFor($connection, $provider)) {
                    return;
                }

                $due++;
                $this->sync->sync($connection, retryFailed: true);
            });

        return $due;
    }
}
