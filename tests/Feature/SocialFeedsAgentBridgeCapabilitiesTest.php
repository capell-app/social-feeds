<?php

declare(strict_types=1);

use Capell\AgentBridge\Contracts\CapellAgentBridgeCapabilityAction;
use Capell\AgentBridge\Data\CapabilityInvocationData;
use Capell\AgentBridge\Enums\CapabilityRiskEnum;
use Capell\AgentBridge\Support\CapellAgentBridgeCapabilityRegistry;
use Capell\Core\Models\Site;
use Capell\SocialFeeds\Bridges\AgentBridge\SocialFeedsAgentBridgeCapabilityProvider;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Config;

uses(TestCase::class);

beforeEach(function (): void {
    Config::set('filament-shield.permissions.separator', ':');
    Config::set('filament-shield.permissions.case', 'pascal');
});

/**
 * @param  list<string>  $permissions
 * @param  list<int>  $assignedSiteIds
 */
function social_feeds_bridge_user(array $permissions, array $assignedSiteIds): User
{
    return new class($permissions, $assignedSiteIds) extends User
    {
        /**
         * @param  list<string>  $grantedPermissions
         * @param  list<int>  $siteIds
         */
        public function __construct(private readonly array $grantedPermissions = [], private readonly array $siteIds = [])
        {
            parent::__construct();
        }

        public function hasRole(string $role): bool
        {
            return false;
        }

        public function checkPermissionTo(string $permission): bool
        {
            return in_array($permission, $this->grantedPermissions, true);
        }

        /** @return SupportCollection<int, int> */
        public function getAssignedSiteIds(): SupportCollection
        {
            return collect($this->siteIds);
        }
    };
}

/**
 * @return list<array<mixed, mixed>>
 */
function social_feeds_bridge_invoke(?Authenticatable $user): array
{
    $registry = new CapellAgentBridgeCapabilityRegistry;
    (new SocialFeedsAgentBridgeCapabilityProvider)->registerCapabilities($registry);
    $capability = $registry->get('capell.social-feeds.sync-status');
    $action = app($capability->actionClass);

    throw_unless($action instanceof CapellAgentBridgeCapabilityAction, RuntimeException::class, 'Expected a Social Feeds Agent Bridge action.');

    $feeds = $action->preview(new CapabilityInvocationData($capability, [], user: $user))->data['feeds'] ?? [];

    return array_values(array_filter(is_array($feeds) ? $feeds : [], is_array(...)));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function social_feeds_bridge_connection(Site $site, array $attributes = []): SocialFeedConnection
{
    return SocialFeedConnection::query()->create([
        'site_id' => $site->getKey(),
        'provider' => 'rss',
        'name' => 'News',
        'status' => SocialFeedConnectionStatus::Connected,
        'sync_status' => 'idle',
        'credentials' => ['feed_url' => 'https://example.test/feed.xml', 'access_token' => 'secret-token-value'],
        ...$attributes,
    ]);
}

it('registers one read-only sync status capability that needs no confirmation', function (): void {
    $registry = new CapellAgentBridgeCapabilityRegistry;
    (new SocialFeedsAgentBridgeCapabilityProvider)->registerCapabilities($registry);
    $capability = $registry->get('capell.social-feeds.sync-status');

    expect($registry->all()->pluck('key')->all())->toBe(['capell.social-feeds.sync-status'])
        ->and($capability->risk)->toBe(CapabilityRiskEnum::Read)
        ->and($capability->needsConfirmation())->toBeFalse();
});

it('lists sync status only for feeds on sites the user may view, without credentials', function (): void {
    $visibleSite = Site::factory()->create();
    $otherSite = Site::factory()->create();
    social_feeds_bridge_connection($visibleSite, [
        'name' => 'Visible feed',
        'status' => SocialFeedConnectionStatus::Error,
        'sync_status' => 'failed',
        'last_sync_error' => 'Request failed with token secret-token-value',
    ]);
    social_feeds_bridge_connection($otherSite, ['name' => 'Hidden feed']);
    $user = social_feeds_bridge_user(['ViewAny:SocialFeedConnection'], [$visibleSite->id]);

    $feeds = social_feeds_bridge_invoke($user);
    $encoded = json_encode($feeds, JSON_THROW_ON_ERROR);

    expect($feeds)->toHaveCount(1)
        ->and($feeds[0]['name'])->toBe('Visible feed')
        ->and($feeds[0]['status'])->toBe('error')
        ->and($feeds[0]['sync_status'])->toBe('failed')
        ->and($encoded)->not->toContain('Hidden feed')
        ->and($encoded)->not->toContain('secret-token-value')
        ->and($encoded)->not->toContain('credentials');
});

it('refuses a caller with no signed-in user and lists nothing for a user without view permission', function (): void {
    $site = Site::factory()->create();
    social_feeds_bridge_connection($site);

    expect(fn (): array => social_feeds_bridge_invoke(null))->toThrow(AuthorizationException::class)
        ->and(social_feeds_bridge_invoke(social_feeds_bridge_user([], [$site->id])))->toBe([]);
});
