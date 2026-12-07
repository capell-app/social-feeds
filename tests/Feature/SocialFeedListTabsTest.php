<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Tests\Feature;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Frontend\Providers\FrontendServiceProvider;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\ListSocialFeedConnections;
use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\Pages\ListSocialFeedItems;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Providers\SocialFeedsServiceProvider;
use Capell\SocialFeeds\Tests\TestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Collection;
use Iterator;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class SocialFeedListTabsTest extends TestCase
{
    use CreatesAdminUser;

    /** @return Iterator<string, array{string, list<string>}> */
    public static function connectionTabs(): Iterator
    {
        yield 'needs attention' => ['needs_attention', ['broken-a', 'broken-b']];
        yield 'connected' => ['connected', ['connected']];
    }

    /** @return Iterator<string, array{string, list<string>}> */
    public static function itemTabs(): Iterator
    {
        yield 'hidden' => ['hidden', ['hidden-a', 'hidden-b']];
        yield 'pinned' => ['pinned', ['pinned']];
    }

    /** @param list<string> $expectedKeys */
    #[Test]
    #[DataProvider('connectionTabs')]
    public function it_counts_connections_that_need_attention_and_shows_only_each_tabs_connections(string $tab, array $expectedKeys): void
    {
        $this->actingAsAdmin();
        $connections = collect([
            'broken-a' => SocialFeedConnectionStatus::Error,
            'broken-b' => SocialFeedConnectionStatus::Error,
            'connected' => SocialFeedConnectionStatus::Connected,
            'pending' => SocialFeedConnectionStatus::Pending,
        ])->map(fn (SocialFeedConnectionStatus $status, string $name): SocialFeedConnection => $this->connection($name, $status));
        $expected = $connections->only($expectedKeys);

        $page = Livewire::test(ListSocialFeedConnections::class)
            ->set('activeTab', $tab)
            ->call('loadTable')
            ->assertSuccessful()
            ->assertCountTableRecords($expected->count())
            ->assertCanSeeTableRecords($expected)
            ->assertCanNotSeeTableRecords($connections->except($expectedKeys));

        $this->assertSame('2', capell_test_instance($page->instance(), ListSocialFeedConnections::class)->getTabs()['needs_attention']->getBadge());
    }

    /** @param list<string> $expectedKeys */
    #[Test]
    #[DataProvider('itemTabs')]
    public function it_counts_hidden_posts_and_shows_only_each_tabs_posts(string $tab, array $expectedKeys): void
    {
        $this->actingAsAdmin();
        $connection = $this->connection('News', SocialFeedConnectionStatus::Connected);
        /** @var Collection<string, SocialFeedItem> $items */
        $items = collect([
            'hidden-a' => ['hidden_at' => now()],
            'hidden-b' => ['hidden_at' => now()],
            'pinned' => ['pinned_at' => now()],
            'plain' => [],
        ])->map(fn (array $state, string $id): SocialFeedItem => SocialFeedItem::query()->create([
            'connection_id' => $connection->getKey(),
            'provider' => 'rss',
            'external_id' => $id,
            'type' => 'text',
            'text' => 'Post ' . $id,
            'published_at' => now(),
            ...$state,
        ]));
        $expected = $items->only($expectedKeys);

        $page = Livewire::test(ListSocialFeedItems::class)
            ->set('activeTab', $tab)
            ->call('loadTable')
            ->assertSuccessful()
            ->assertCountTableRecords($expected->count())
            ->assertCanSeeTableRecords($expected)
            ->assertCanNotSeeTableRecords($items->except($expectedKeys));

        $this->assertSame('2', capell_test_instance($page->instance(), ListSocialFeedItems::class)->getTabs()['hidden']->getBadge());
    }

    /** @return list<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...array_values(parent::getPackageProviders($app)), AdminServiceProvider::class, FrontendServiceProvider::class, SocialFeedsServiceProvider::class, AdminPanelProvider::class, LivewireServiceProvider::class];
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);
        CapellCore::forcePackageInstalled(AdminServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(FrontendServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(SocialFeedsServiceProvider::$packageName);
    }

    private function connection(string $name, SocialFeedConnectionStatus $status): SocialFeedConnection
    {
        return SocialFeedConnection::query()->create([
            'name' => $name,
            'provider' => 'rss',
            'status' => $status,
            'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
        ]);
    }
}
