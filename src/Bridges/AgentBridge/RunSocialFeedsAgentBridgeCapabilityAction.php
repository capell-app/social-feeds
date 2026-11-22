<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Bridges\AgentBridge;

use Capell\AgentBridge\Contracts\CapellAgentBridgeCapabilityAction;
use Capell\AgentBridge\Data\CapabilityInvocationData;
use Capell\AgentBridge\Data\CapabilityResultData;
use Capell\Core\Support\Permissions\PermissionTeamContext;
use Capell\SocialFeeds\Actions\RedactSocialFeedSyncErrorAction;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;
use RuntimeException;

/**
 * Reports each feed connection's sync status to Agent Bridge, read-only.
 *
 * A connection is listed only when the user the token acts as passes the same
 * SocialFeedConnectionPolicy view check the admin list uses, in the permission team
 * of that connection's site. Credentials, tokens and the reconnect fingerprint are
 * never read into the output, and the last sync error is redacted again on the way out.
 */
final class RunSocialFeedsAgentBridgeCapabilityAction implements CapellAgentBridgeCapabilityAction
{
    private const int MAX_SCANNED_CONNECTIONS = 500;

    #[Override]
    public function preview(CapabilityInvocationData $invocation): CapabilityResultData
    {
        return match ($invocation->capability->key) {
            SocialFeedsAgentBridgeCapabilityProvider::SYNC_STATUS => $this->syncStatus($invocation),
            default => throw new RuntimeException(sprintf('Unsupported Social Feeds Agent Bridge capability [%s].', $invocation->capability->key)),
        };
    }

    #[Override]
    public function execute(CapabilityInvocationData $invocation): CapabilityResultData
    {
        return $this->preview($invocation);
    }

    private function syncStatus(CapabilityInvocationData $invocation): CapabilityResultData
    {
        $user = $invocation->user;

        throw_unless(
            $user instanceof Authenticatable,
            AuthorizationException::class,
            __('capell-social-feeds::package.agent_bridge.authenticated_user_required'),
        );

        $limit = min(50, max(1, $this->intPayload($invocation, 'limit') ?? 20));
        $siteId = $this->intPayload($invocation, 'site_id');
        $query = SocialFeedConnection::query()->withCount('items')->orderBy('id');

        if ($siteId !== null) {
            $query->where('site_id', $siteId);
        }

        $feeds = [];
        $scanned = 0;

        foreach ($query->lazyById(100) as $connection) {
            if (++$scanned > self::MAX_SCANNED_CONNECTIONS) {
                break;
            }

            if (! $this->canView($user, $connection)) {
                continue;
            }

            $feeds[] = $this->connectionPayload($connection);

            if (count($feeds) >= $limit) {
                break;
            }
        }

        return new CapabilityResultData(
            ok: true,
            message: __('capell-social-feeds::package.agent_bridge.sync_status_result'),
            data: ['feeds' => $feeds],
        );
    }

    private function canView(Authenticatable $user, SocialFeedConnection $connection): bool
    {
        return (bool) PermissionTeamContext::run(
            $connection->site_id,
            static fn (): bool => Gate::forUser($user)->allows('view', $connection),
            $user instanceof Model ? $user : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionPayload(SocialFeedConnection $connection): array
    {
        $error = $connection->last_sync_error;

        return [
            'id' => $connection->id,
            'site_id' => $connection->site_id,
            'name' => $connection->name,
            'provider' => $connection->provider,
            'status' => $connection->status->value,
            'sync_status' => $connection->sync_status,
            'last_synced_at' => $connection->last_synced_at?->toISOString(),
            'last_sync_error' => is_string($error) && $error !== '' ? RedactSocialFeedSyncErrorAction::run($error, $connection) : null,
            'needs_reconnect' => $connection->needsReconnect(),
            'item_count' => $this->itemCount($connection),
        ];
    }

    private function itemCount(SocialFeedConnection $connection): int
    {
        $count = $connection->getAttribute('items_count');

        return is_int($count) ? $count : 0;
    }

    private function intPayload(CapabilityInvocationData $invocation, string $key): ?int
    {
        $value = $invocation->payload[$key] ?? null;

        return is_int($value) ? $value : null;
    }
}
