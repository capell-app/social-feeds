<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Tests\Feature;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Frontend\Providers\FrontendServiceProvider;
use Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction;
use Capell\SocialFeeds\Data\SocialFeedPostData;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedItemType;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\CreateSocialFeedConnection;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\EditSocialFeedConnection;
use Capell\SocialFeeds\Filament\Resources\SocialFeedConnections\Pages\ListSocialFeedConnections;
use Capell\SocialFeeds\Filament\Resources\SocialFeedItems\Pages\ListSocialFeedItems;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Providers\SocialFeedsServiceProvider;
use Capell\SocialFeeds\Tests\TestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Closure;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;

final class ConnectionFormTest extends TestCase
{
    use CreatesAdminUser;

    public function test_changing_the_blocked_words_keeps_the_saved_token(): void
    {
        $this->actingAsAdmin();
        $credentials = ['access_token' => 'IGsavedToken000001', 'expires_at' => '2027-02-01T00:00:00+00:00'];
        $connection = $this->connection('instagram', $credentials);

        $component = Livewire::test(EditSocialFeedConnection::class, ['record' => $connection->getRouteKey()]);
        expect($component->html())->not->toContain('IGsavedToken000001');
        $component->set('data.blocked_words', ['sale'])->call('save')->assertHasNoErrors();

        expect($connection->refresh()->credentials)->toEqual($credentials)
            ->and($connection->blocked_words)->toBe(['sale']);
    }

    public function test_a_new_token_replaces_the_saved_one_and_its_expiry_date(): void
    {
        $this->actingAsAdmin();
        $connection = $this->connection('instagram', ['access_token' => 'IGsavedToken000001', 'expires_at' => '2027-02-01T00:00:00+00:00']);

        Livewire::test(EditSocialFeedConnection::class, ['record' => $connection->getRouteKey()])
            ->set('data.credentials.access_token', 'IGpastedToken00001')
            ->call('save')
            ->assertHasNoErrors();

        expect($connection->refresh()->credentials)->toBe(['access_token' => 'IGpastedToken00001']);
    }

    public function test_the_feed_address_is_shown_and_kept(): void
    {
        $this->actingAsAdmin();
        $connection = $this->connection('rss', ['feed_url' => 'https://example.test/feed.xml']);

        Livewire::test(EditSocialFeedConnection::class, ['record' => $connection->getRouteKey()])
            ->assertSet('data.credentials.feed_url', 'https://example.test/feed.xml')
            ->set('data.name', 'Renamed')
            ->call('save')
            ->assertHasNoErrors();

        expect($connection->refresh()->credentials)->toBe(['feed_url' => 'https://example.test/feed.xml'])
            ->and($connection->name)->toBe('Renamed');
    }

    public function test_a_name_that_is_taken_on_the_site_gets_an_answer_beside_the_field(): void
    {
        $this->actingAsAdmin();
        $connection = $this->connection('rss', ['feed_url' => 'https://example.test/feed.xml']);
        $new = ['provider' => 'rss', 'site_id' => $connection->site_id, 'credentials' => ['feed_url' => 'https://example.test/other.xml']];

        Livewire::test(CreateSocialFeedConnection::class)->fillForm([...$new, 'name' => $connection->name])->call('create')->assertHasFormErrors(['name']);
        expect(SocialFeedConnection::query()->count())->toBe(1);

        Livewire::test(CreateSocialFeedConnection::class)->fillForm([...$new, 'name' => 'Another name'])->call('create')->assertHasNoFormErrors();
        expect(SocialFeedConnection::query()->count())->toBe(2);
    }

    public function test_a_person_chooses_whether_a_feed_is_connected_and_sees_a_fault_where_there_is_one(): void
    {
        $this->actingAsAdmin();
        $offers = static fn (string ...$choices): Closure => static fn (Select $select): bool => array_keys($select->getOptions()) === $choices;
        $connection = $this->connection('rss', ['feed_url' => 'https://example.test/feed.xml']);
        $connection->forceFill(['status' => SocialFeedConnectionStatus::Error])->save();

        Livewire::test(CreateSocialFeedConnection::class)->assertFormFieldExists('status', $offers('connected', 'disconnected'));
        Livewire::test(EditSocialFeedConnection::class, ['record' => $connection->getRouteKey()])->assertFormFieldExists('status', $offers('connected', 'disconnected', 'error'));
    }

    public function test_the_list_speaks_the_language_of_the_admin(): void
    {
        $this->actingAsAdmin();
        app()->setLocale('de');
        $connection = $this->connection('rss', ['feed_url' => 'https://example.test/feed.xml']);
        $connection->forceFill(['sync_status' => 'failed'])->save();

        Livewire::test(ListSocialFeedConnections::class)
            ->assertTableColumnFormattedStateSet('provider', 'RSS / Atom', $connection)
            ->assertTableColumnFormattedStateSet('status', 'Verbunden', $connection)
            ->assertTableColumnFormattedStateSet('sync_status', 'Fehlgeschlagen', $connection);

        UpsertSocialFeedItemsAction::run($connection, [new SocialFeedPostData(externalId: 'a', type: SocialFeedItemType::Image, text: 'Hallo')]);
        Livewire::test(ListSocialFeedItems::class)->assertTableColumnFormattedStateSet('type', 'Bild', SocialFeedItem::query()->sole());
    }

    public function test_a_new_connection_cannot_be_saved_without_what_its_network_needs(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateSocialFeedConnection::class)
            ->set('data.name', 'News')
            ->set('data.provider', 'rss')
            ->call('create')
            ->assertHasErrors(['data.credentials.feed_url']);

        expect(SocialFeedConnection::query()->count())->toBe(0);
    }

    #[Override]
    protected function getPackageServiceName(): string
    {
        return 'capell-social-feeds';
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

    /** @param  array<string, mixed>  $credentials */
    private function connection(string $provider, array $credentials): SocialFeedConnection
    {
        return SocialFeedConnection::query()->create([
            'site_id' => Site::factory()->create()->getKey(),
            'provider' => $provider,
            'name' => 'Our feed',
            'status' => 'connected',
            'credentials' => $credentials,
        ]);
    }
}
