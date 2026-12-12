<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\FilamentShieldServiceProvider;
use Capell\Admin\Filament\Pages\SettingsPage;
use Capell\Core\Contracts\Security\ResolvesHostAddresses;
use Capell\Core\Models\Site;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Filament\Clusters\SocialFeedsCluster;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\ListSocialFeedConnections;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\SocialFeedConnectionResource;
use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\SocialFeedItemResource;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Policies\AbstractSocialFeedsResourcePolicy;
use Capell\SocialFeeds\Policies\SocialFeedConnectionPolicy;
use Capell\SocialFeeds\Policies\SocialFeedItemPolicy;
use Capell\SocialFeeds\Tests\Fixtures\StaticSocialFeedHostResolver;
use Capell\SocialFeeds\Tests\TestCase;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\PanelRegistry;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

uses(TestCase::class);

beforeEach(function (): void {
    app()->register(FilamentShieldServiceProvider::class);
    $panel = Panel::make()->id('admin')->path('admin')->default();
    resolve(PanelRegistry::class)->register($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Route::name('filament.admin.')->group(static function () use ($panel): void {
        // The page breadcrumb links to the cluster, so its route has to exist too.
        SocialFeedsCluster::registerRoutes($panel);
        SocialFeedConnectionResource::registerRoutes($panel);
    });
    Site::factory()->create(['id' => 10]);
    Site::factory()->create(['id' => 20]);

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

        public function hasRole(string $role): bool
        {
            return false;
        }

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

it('displays the translated connection key helper', function (): void {
    expect(resolve(Translator::class)->has('capell-social-feeds::package.fields.handle_help'))->toBeTrue();
    $fields = SocialFeedConnectionResource::form(Schema::make(new SettingsPage)->state(['provider' => 'bluesky']))->getFlatFields(withHidden: true);

    expect($fields)->toHaveKey('credentials.handle');
    $field = $fields['credentials.handle'];

    $helper = $field->getChildSchema('below_content')?->getComponents()[0] ?? null;
    expect($helper)->toBeInstanceOf(Text::class);
    throw_unless($helper instanceof Text, RuntimeException::class);

    expect($field->getLabel())->toBe(__('capell-social-feeds::package.fields.handle'))
        ->and($helper->getContent())->toBe(__('capell-social-feeds::package.fields.handle_help'));
});
it('reports failed sync and recovers through the real table after correcting the URL', function (): void {
    $this->actingAs(socialFeedsPolicyActor([
        socialFeedsPolicyPermission('view_any', 'SocialFeedConnection'),
        socialFeedsPolicyPermission('update', 'SocialFeedConnection'),
    ]));
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver([
        'example.test' => ['93.184.216.34'],
    ]));
    Http::preventStrayRequests();
    Http::fake(['https://example.test/feed.xml' => Http::response('<rss version="2.0"><channel><item><guid>recovered</guid><title>Recovered</title></item></channel></rss>')]);
    $connection = SocialFeedConnection::query()->create([
        'site_id' => 10, 'provider' => 'x', 'name' => 'Repairable', 'status' => 'connected', 'credentials' => [],
    ]);

    $component = Livewire::test(ListSocialFeedConnections::class)
        ->callAction(TestAction::make('sync_now')->table($connection));

    Notification::assertNotified(Notification::make('capell_social_feeds_connection_sync_failed')
        ->title(__('capell-social-feeds::package.notifications.connection_sync_failed'))
        ->body(__('capell-social-feeds::package.notifications.connection_sync_repair'))
        ->danger());
    expect($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error);

    $connection->update(['credentials' => ['feed_url' => 'https://example.test/feed.xml']]);
    $component->callAction(TestAction::make('sync_now')->table($connection));

    expect($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Connected)
        ->and($connection->last_sync_error)->toBeNull()
        ->and($connection->items()->where('external_id', 'recovered')->exists())->toBeTrue();
    Http::assertSentCount(1);
});

it('keeps healthy empty feeds successful and inactive connections protected', function (string $status): void {
    $this->actingAs(socialFeedsPolicyActor([
        socialFeedsPolicyPermission('view_any', 'SocialFeedConnection'),
        socialFeedsPolicyPermission('update', 'SocialFeedConnection'),
    ]));
    app()->instance(ResolvesHostAddresses::class, new StaticSocialFeedHostResolver(['example.test' => ['93.184.216.34']]));
    Http::fake(['*' => Http::response('<rss version="2.0"><channel><title>Empty</title></channel></rss>')]);
    $connection = SocialFeedConnection::query()->create([
        'site_id' => 10, 'provider' => 'rss', 'name' => 'Empty', 'status' => $status,
        'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
    ]);
    $component = Livewire::test(ListSocialFeedConnections::class);
    $action = TestAction::make('sync_now')->table($connection);
    if ($status === 'connected') {
        $component->callAction($action);
        Notification::assertNotified(Notification::make('capell_social_feeds_connection_synced')
            ->title(trans_choice('capell-social-feeds::package.notifications.connection_synced', 0, ['count' => 0]))->success());
        Http::assertSentCount(1);
    } else {
        $component->assertActionDisabled($action)->callAction($action);
        Http::assertNothingSent();
    }

    expect($connection->refresh()->status->value)->toBe($status);
})->with(['connected', 'disconnected', 'pending']);

it('refuses sync actions for foreign sites and view only operators', function (bool $foreign): void {
    $permissions = [socialFeedsPolicyPermission('view_any', 'SocialFeedConnection')];
    if ($foreign) {
        $permissions[] = socialFeedsPolicyPermission('update', 'SocialFeedConnection');
    }

    $this->actingAs(socialFeedsPolicyActor($permissions));
    Http::fake();
    $connection = SocialFeedConnection::query()->create([
        'site_id' => $foreign ? 20 : 10, 'provider' => 'bluesky', 'name' => 'Denied', 'status' => 'connected', 'sync_status' => 'failed', 'credentials' => [],
    ]);
    Livewire::test(ListSocialFeedConnections::class)
        ->call('mountAction', 'sync_now', [], ['table' => true, 'recordKey' => (string) $connection->id])
        ->call('callMountedAction');
    expect($connection->refresh()->sync_status)->toBe('failed')
        ->and($connection->status)->toBe(SocialFeedConnectionStatus::Connected);
    Http::assertNothingSent();
})->with([true, false]);
