<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\FilamentShieldServiceProvider;
use Capell\Core\Models\Site;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\SocialFeedItemResource;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Policies\AbstractSocialFeedsResourcePolicy;
use Capell\SocialFeeds\Policies\SocialFeedConnectionPolicy;
use Capell\SocialFeeds\Policies\SocialFeedItemPolicy;
use Capell\SocialFeeds\Tests\TestCase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;

uses(TestCase::class);

beforeEach(function (): void {
    app()->register(FilamentShieldServiceProvider::class);

    Config::set('filament-shield.permissions.separator', ':');
    Config::set('filament-shield.permissions.case', 'pascal');
});

it('exposes social feed connection and cached item resources when installed', function (): void {
    expect(SocialFeedConnectionResource::shouldRegisterNavigation())->toBeTrue()
        ->and(SocialFeedItemResource::shouldRegisterNavigation())->toBeTrue()
        ->and(SocialFeedConnectionResource::getModel())->toBe(SocialFeedConnection::class)
        ->and(SocialFeedItemResource::getModel())->toBe(SocialFeedItem::class);
});

it('denies social feed resources to ordinary panel users without permissions', function (): void {
    $user = socialFeedsPolicyActor();

    expect((new SocialFeedConnectionPolicy)->viewAny($user))->toBeFalse()
        ->and((new SocialFeedItemPolicy)->viewAny($user))->toBeFalse();
});

it('allows social feed resource access with matching shield permissions', function (): void {
    $user = socialFeedsPolicyActor([
        socialFeedsPolicyPermission('view_any', 'SocialFeedConnection'),
        socialFeedsPolicyPermission('update', 'SocialFeedConnection'),
        socialFeedsPolicyPermission('view_any', 'SocialFeedItem'),
    ]);
    $connection = new SocialFeedConnection(['site_id' => 10]);

    expect((new SocialFeedConnectionPolicy)->viewAny($user))->toBeTrue()
        ->and((new SocialFeedConnectionPolicy)->update($user, $connection))->toBeTrue()
        ->and((new SocialFeedItemPolicy)->viewAny($user))->toBeTrue();
});

it('blocks social feed record access outside assigned sites including synced items', function (): void {
    $user = socialFeedsPolicyActor([
        socialFeedsPolicyPermission('view_any', 'SocialFeedConnection'),
        socialFeedsPolicyPermission('update', 'SocialFeedConnection'),
        socialFeedsPolicyPermission('view_any', 'SocialFeedItem'),
    ], assignedSiteIds: collect([10]));
    $connection = new SocialFeedConnection(['site_id' => 20]);
    $item = new SocialFeedItem;
    $item->setRelation('connection', $connection);

    expect((new SocialFeedConnectionPolicy)->view($user, $connection))->toBeFalse()
        ->and((new SocialFeedConnectionPolicy)->update($user, $connection))->toBeFalse()
        ->and((new SocialFeedItemPolicy)->view($user, $item))->toBeFalse();
});

it('registers policies for social feed Filament resource models', function (): void {
    expect(Gate::getPolicyFor(SocialFeedConnection::class))->toBeInstanceOf(SocialFeedConnectionPolicy::class)
        ->and(Gate::getPolicyFor(SocialFeedItem::class))->toBeInstanceOf(SocialFeedItemPolicy::class);
});

it('scopes admin connection and item queries to assigned sites', function (): void {
    $assignedSite = Site::factory()->create();
    $otherSite = Site::factory()->create();
    $actor = socialFeedsPolicyActor(assignedSiteIds: collect([(int) $assignedSite->getKey()]));
    auth()->setUser($actor);

    $assignedConnection = SocialFeedConnection::query()->create([
        'site_id' => $assignedSite->getKey(),
        'provider' => 'rss',
        'name' => 'Assigned',
        'status' => 'connected',
    ]);
    $otherConnection = SocialFeedConnection::query()->create([
        'site_id' => $otherSite->getKey(),
        'provider' => 'rss',
        'name' => 'Other',
        'status' => 'connected',
    ]);
    SocialFeedItem::query()->create(['connection_id' => $assignedConnection->getKey(), 'provider' => 'rss', 'external_id' => 'assigned', 'type' => 'link']);
    SocialFeedItem::query()->create(['connection_id' => $otherConnection->getKey(), 'provider' => 'rss', 'external_id' => 'other', 'type' => 'link']);

    expect(SocialFeedConnectionResource::getEloquentQuery()->pluck('name')->all())->toBe(['Assigned'])
        ->and(SocialFeedItemResource::getEloquentQuery()->pluck('external_id')->all())->toBe(['assigned']);
});

/**
 * @param  list<string>  $permissions
 * @param  SupportCollection<int, int>|null  $assignedSiteIds
 */
function socialFeedsPolicyActor(array $permissions = [], ?SupportCollection $assignedSiteIds = null): User
{
    $user = new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        /** @var list<string> */
        public array $permissions = [];

        /** @var SupportCollection<int, int> */
        public SupportCollection $assignedSiteIds;

        public function checkPermissionTo(string $permission): bool
        {
            return in_array($permission, $this->permissions, true);
        }

        /** @return SupportCollection<int, int> */
        public function getAssignedSiteIds(): SupportCollection
        {
            return $this->assignedSiteIds;
        }
    };

    $user->permissions = $permissions;
    $user->assignedSiteIds = $assignedSiteIds ?? collect([10]);

    return $user;
}

function socialFeedsPolicyPermission(string $ability, string $subject): string
{
    return (new class($ability, $subject) extends AbstractSocialFeedsResourcePolicy
    {
        public function __construct(
            private readonly string $ability,
            private readonly string $policySubject,
        ) {}

        public function permissionName(): string
        {
            return self::permission($this->ability, $this->policySubject);
        }

        protected static function subject(): string
        {
            return 'SocialFeedConnection';
        }
    })->permissionName();
}
