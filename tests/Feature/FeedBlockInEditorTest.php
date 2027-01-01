<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Tests\Feature;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Frontend\Providers\FrontendServiceProvider;
use Capell\SocialFeeds\Actions\ResolveSocialFeedConnectionOptionsAction;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Providers\SocialFeedsServiceProvider;
use Capell\SocialFeeds\Tests\Fixtures\SocialFeedBuilderForm;
use Capell\SocialFeeds\Tests\TestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;

final class FeedBlockInEditorTest extends TestCase
{
    use CreatesAdminUser;

    public function test_an_editor_adds_the_block_and_shows_a_connection_of_the_site(): void
    {
        $this->actingAsAdmin();
        $site = Site::factory()->create();
        $connection = $this->connection($site, 'Our news');

        $form = Livewire::test(SocialFeedBuilderForm::class, ['siteId' => $site->getKey()])->set('data.blocks', []);
        $form->callAction(TestAction::make('add')->schemaComponent('blocks')->arguments(['block' => 'social-feed']));

        $key = array_key_first($form->get('data.blocks'));
        $form->set("data.blocks.{$key}.data.connection_id", $connection->getKey())->call('save')->assertHasNoErrors();

        expect($this->savedBlock($form))->toMatchArray(['connection_id' => $connection->getKey(), 'layout' => 'grid']);
    }

    public function test_the_block_can_show_every_connection_of_the_site(): void
    {
        $this->actingAsAdmin();
        $site = Site::factory()->create();

        $form = Livewire::test(SocialFeedBuilderForm::class, ['siteId' => $site->getKey(), 'state' => ['limit' => 3]])->call('save')->assertHasNoErrors();

        expect($this->savedBlock($form)['connection_id'])->toBeNull();
    }

    public function test_a_connection_of_another_site_is_neither_offered_nor_saved(): void
    {
        $this->actingAsAdmin();
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $own = $this->connection($site, 'Our news');
        $foreign = $this->connection($other, 'Their news');
        $page = Page::factory()->create(['site_id' => $site->getKey()]);

        // The page decides, also where the editor stands in another site.
        expect(ResolveSocialFeedConnectionOptionsAction::run($page, $other))->toBe([$own->id => 'Our news']);

        $form = Livewire::test(SocialFeedBuilderForm::class, [
            'siteId' => $site->getKey(), 'state' => ['connection_id' => $foreign->getKey(), 'limit' => 3],
        ])->assertSee(__('capell-social-feeds::package.blocks.social_feed.connection_gone'));
        $key = array_key_first($form->get('data.blocks'));
        $form->call('save')->assertHasErrors(["data.blocks.{$key}.data.connection_id"]);
    }

    public function test_somebody_without_the_site_is_offered_no_connection_of_it(): void
    {
        $site = Site::factory()->create();
        $this->connection($site, 'Our news');
        $this->actingAs(User::factory()->createOne());

        expect(ResolveSocialFeedConnectionOptionsAction::run($site))->toBe([]);
    }

    public function test_a_stored_layout_or_column_count_that_is_not_offered_opens_and_saves(): void
    {
        $this->actingAsAdmin();
        $site = Site::factory()->create();

        $form = Livewire::test(SocialFeedBuilderForm::class, [
            'siteId' => $site->getKey(), 'state' => ['layout' => 'carousel', 'columns' => 6, 'limit' => 3],
        ])->call('save')->assertHasNoErrors();

        expect($this->savedBlock($form))->toMatchArray(['layout' => 'grid', 'columns' => 4]);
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

    /** @return array<string, mixed> */
    private function savedBlock(Testable $form): array
    {
        $blocks = array_values($form->get('saved.blocks'));
        expect($blocks)->toHaveCount(1)->and($blocks[0]['type'])->toBe('social-feed');

        return $blocks[0]['data'];
    }

    private function connection(Site $site, string $name): SocialFeedConnection
    {
        return SocialFeedConnection::query()->create([
            'site_id' => $site->getKey(),
            'provider' => 'rss',
            'name' => $name,
            'status' => 'connected',
            'credentials' => ['feed_url' => 'https://example.test/feed.xml'],
        ]);
    }
}
