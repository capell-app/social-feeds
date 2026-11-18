<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Data\SocialFeedSyncSummaryData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static SocialFeedSyncSummaryData run(?int $connectionId = null, ?int $limit = null)
 */
final class SyncSocialFeedConnectionsAction
{
    use AsFake;
    use AsObject;

    /**
     * Without an ID this syncs every connection that can recover on its own: connected ones, and ones that failed for
     * a reason a retry can fix. A connection whose provider refused its credentials waits until an editor saves new
     * ones, because repeating the request cannot succeed and would only add noise.
     */
    public function handle(?int $connectionId = null, ?int $limit = null): SocialFeedSyncSummaryData
    {
        /** @var Collection<int, SocialFeedConnection> $connections */
        $connections = $connectionId !== null
            ? new Collection([SocialFeedConnection::query()->findOrFail($connectionId)])
            : SocialFeedConnection::query()
                ->whereIn('status', [SocialFeedConnectionStatus::Connected, SocialFeedConnectionStatus::Error])
                ->orderBy('id')
                ->get()
                ->filter(fn (SocialFeedConnection $connection): bool => $this->isDue($connection))
                ->values();

        $sync = resolve(SyncSocialFeedConnectionAction::class);
        $items = 0;
        $succeeded = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($connections as $connection) {
            $result = $sync->sync($connection, $limit, retryFailed: true);

            if ($result->outcome === SocialFeedSyncOutcome::Succeeded) {
                $succeeded++;
                $items += $result->count;
            } elseif ($result->outcome === SocialFeedSyncOutcome::Skipped) {
                $skipped++;
            } else {
                $failed++;
            }
        }

        return new SocialFeedSyncSummaryData($items, $succeeded, $failed, $skipped);
    }

    private function isDue(SocialFeedConnection $connection): bool
    {
        if (! $connection->needsReconnect()) {
            return true;
        }

        $flaggedWith = $connection->reconnect_fingerprint;

        // Saving different credentials is how an editor says the problem is fixed. Repeating the request with the
        // credentials the provider already refused cannot succeed.
        return is_string($flaggedWith) && ! hash_equals($flaggedWith, $connection->credentialsFingerprint());
    }
}
