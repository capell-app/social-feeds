<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Actions;

use Capell\SocialFeeds\Data\SocialFeedSyncResultData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Support\SocialFeedProviderRegistry;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static int run(SocialFeedConnection|int $connection, ?int $limit = null)
 */
final class SyncSocialFeedConnectionAction
{
    use AsFake;
    use AsObject;

    public function __construct(private readonly SocialFeedProviderRegistry $providers) {}

    public function handle(SocialFeedConnection|int $connection, ?int $limit = null): int
    {
        return $this->sync($connection, $limit)->count;
    }

    public function sync(SocialFeedConnection|int $connection, ?int $limit = null, bool $retryFailed = false): SocialFeedSyncResultData
    {
        $connection = is_int($connection) ? SocialFeedConnection::query()->findOrFail($connection) : $connection;

        // Re-read persisted state so a stale admin record cannot reconnect an
        // intentionally disconnected connection.
        $connection->refresh();

        if (! $connection->isConnected() && (! $retryFailed || $connection->status !== SocialFeedConnectionStatus::Error)) {
            return new SocialFeedSyncResultData(SocialFeedSyncOutcome::Skipped);
        }

        $eligibleStatuses = [SocialFeedConnectionStatus::Connected, SocialFeedConnectionStatus::Error];
        $started = $connection->newQuery()->whereKey($connection->getKey())
            ->whereIn('status', $retryFailed ? $eligibleStatuses : [SocialFeedConnectionStatus::Connected])
            ->update([
                'sync_status' => 'running',
                'last_sync_started_at' => now(),
                'last_sync_error' => null,
            ]);
        if ($started === 0) {
            return new SocialFeedSyncResultData(SocialFeedSyncOutcome::Skipped);
        }

        $connection->refresh();

        // Preserve the credentials used by this fetch even if they are rotated
        // while HTTP is in flight or the provider refreshes its model.
        $fetchConnection = clone $connection;

        try {
            $provider = $this->providers->getOrFail($connection->provider);
            $posts = $provider->fetch($connection, $limit ?? (int) config('capell-social-feeds.default_limit', 12));

            // Keep HTTP outside the transaction. Lock the persisted connection while
            // checking eligibility, saving items and completing the sync, so a
            // concurrent disconnect either wins first or is applied after commit.
            return $connection->getConnection()->transaction(function () use ($connection, $posts, $eligibleStatuses): SocialFeedSyncResultData {
                $current = $connection->newQuery()->whereKey($connection->getKey())->lockForUpdate()->firstOrFail();
                if (! in_array($current->status, $eligibleStatuses, true)) {
                    return $this->skip($current);
                }

                $count = UpsertSocialFeedItemsAction::run($current, $posts);
                // A persistence listener may also change state on this connection.
                // The conditional write protects that state as well as the row lock.
                $updated = $current->newQuery()->whereKey($current->getKey())->whereIn('status', $eligibleStatuses)->update([
                    'status' => SocialFeedConnectionStatus::Connected,
                    'sync_status' => 'idle',
                    'last_synced_at' => now(),
                    'last_sync_error' => null,
                ]);

                return $updated === 0
                    ? $this->skip($current)
                    : new SocialFeedSyncResultData(SocialFeedSyncOutcome::Succeeded, $count);
            });
        } catch (Throwable $throwable) {
            $result = $connection->getConnection()->transaction(function () use ($connection, $fetchConnection, $throwable, $eligibleStatuses): SocialFeedSyncResultData {
                $current = $connection->newQuery()->whereKey($connection->getKey())->lockForUpdate()->firstOrFail();
                if (! in_array($current->status, $eligibleStatuses, true)) {
                    return $this->skip($current);
                }

                $updated = $current->newQuery()->whereKey($current->getKey())->whereIn('status', $eligibleStatuses)->update([
                    'status' => SocialFeedConnectionStatus::Error,
                    'sync_status' => 'failed',
                    'last_sync_error' => RedactSocialFeedSyncErrorAction::run($throwable, $fetchConnection, $current),
                ]);

                return $updated === 0
                    ? $this->skip($current)
                    : new SocialFeedSyncResultData(SocialFeedSyncOutcome::Failed);
            });

            report_if($result->outcome === SocialFeedSyncOutcome::Failed, $throwable);

            return $result;
        }
    }

    /**
     * @return array<int, WithoutOverlapping>
     */
    public function getJobMiddleware(SocialFeedConnection|int $connection): array
    {
        $connectionId = $connection instanceof SocialFeedConnection ? (int) $connection->getKey() : $connection;

        return [
            new WithoutOverlapping(sprintf('capell-social-feeds.sync.%d', $connectionId))->expireAfter(3600),
        ];
    }

    private function skip(SocialFeedConnection $connection): SocialFeedSyncResultData
    {
        $connection->newQuery()->whereKey($connection->getKey())->update(['sync_status' => 'idle']);

        return new SocialFeedSyncResultData(SocialFeedSyncOutcome::Skipped);
    }
}
