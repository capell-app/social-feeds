<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers;

use Capell\BlockLibrary\Contracts\BlockDefinitionProvider;
use Capell\BlockLibrary\Support\BuilderBlockDiscovery;
use Capell\Core\Data\VendorAssetData;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\TableName;
use Capell\Frontend\Events\FrontendRenderPreparing;
use Capell\SocialFeeds\Actions\PrepareSocialFeedBlocksAction;
use Capell\SocialFeeds\Blocks\SocialFeedBlockDefinitionProvider;
use Capell\SocialFeeds\Bridges\AgentBridge\SocialFeedsAgentBridgeCapabilityProvider;
use Capell\SocialFeeds\Console\Commands\RenewSocialFeedCredentialsCommand;
use Capell\SocialFeeds\Console\Commands\SeedSocialFeedsScreenshotFixtureCommand;
use Capell\SocialFeeds\Console\Commands\SyncSocialFeedsCommand;
use Capell\SocialFeeds\Contracts\SocialFeedHostResolver;
use Capell\SocialFeeds\Contracts\SocialFeedProviderProvider;
use Capell\SocialFeeds\Filament\BuilderBlocks\SocialFeedBuilderBlock;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Models\SocialFeedItem;
use Capell\SocialFeeds\Models\SocialFeedOAuthState;
use Capell\SocialFeeds\Support\DefaultSocialFeedProviderProvider;
use Capell\SocialFeeds\Support\DnsSocialFeedHostResolver;
use Capell\SocialFeeds\Support\PreparedSocialFeeds;
use Capell\SocialFeeds\Support\SocialFeedProviderRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Override;
use Spatie\LaravelPackageTools\Package;

final class SocialFeedsServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-social-feeds';

    public static string $packageName = 'capell-app/social-feeds';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile()
            ->hasViews(self::$name)
            ->hasTranslations()
            ->hasCommands([
                RenewSocialFeedCredentialsCommand::class,
                SeedSocialFeedsScreenshotFixtureCommand::class,
                SyncSocialFeedsCommand::class,
            ])
            ->hasMigrations([
                '2026_06_04_000001_create_social_feed_connections_table',
                '2026_06_04_000002_create_social_feed_items_table',
                '2026_06_04_000003_create_social_feed_oauth_states_table',
                '2026_07_09_000001_add_render_index_to_social_feed_items_table',
                '2026_10_04_000001_remove_implicit_timestamp_updates_from_social_feeds',
                '2026_11_15_000001_add_moderation_to_social_feeds',
                '2026_12_30_000010_index_the_columns_social_feeds_looks_up',
            ]);
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->register(AdminServiceProvider::class);

        $this->app->singleton(SocialFeedHostResolver::class, DnsSocialFeedHostResolver::class);
        $this->app->singleton(SocialFeedProviderRegistry::class);
        $this->app->scoped(PreparedSocialFeeds::class);

        $this->app->tag([DefaultSocialFeedProviderProvider::class], SocialFeedProviderProvider::TAG);
        $this->app->tag([SocialFeedBlockDefinitionProvider::class], BlockDefinitionProvider::TAG);
        $this->registerAgentBridgeIntegration();

        $this->callAfterResolving(BuilderBlockDiscovery::class, static function (BuilderBlockDiscovery $discovery): void {
            $discovery->register(SocialFeedBuilderBlock::class);
        });

        $this->callAfterResolving(SocialFeedProviderRegistry::class, function (SocialFeedProviderRegistry $registry): void {
            foreach ($this->app->tagged(SocialFeedProviderProvider::TAG) as $provider) {
                if (! $provider instanceof SocialFeedProviderProvider) {
                    continue;
                }

                $provider->registerProviders($registry);
            }
        });
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        Event::listen(FrontendRenderPreparing::class, static function (FrontendRenderPreparing $event): void {
            PrepareSocialFeedBlocksAction::run($event->renderContext);
        });

        $this->surface()->models([
            SocialFeedConnection::class,
            SocialFeedItem::class,
            SocialFeedOAuthState::class,
        ]);

        CapellCore::registerVendorAsset(VendorAssetData::tailwindImport('resources/css/social-feed.css', self::$packageName));

        CapellCore::registerProtectedTable(TableName::resolve('social_feed_connections'));
        CapellCore::registerProtectedTable(TableName::resolve('social_feed_items'));
        CapellCore::registerProtectedTable(TableName::resolve('social_feed_oauth_states'));

        // Tokens such as Instagram's lapse after about 60 days and renew only when asked, so this runs whether or not
        // the hourly fetch is on.
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->command('capell:social-feeds:renew-credentials')
                ->daily()
                ->withoutOverlapping();
        });

        if ((bool) config('capell-social-feeds.sync_schedule_enabled', false)) {
            $this->registerSchedule(function (Schedule $schedule): void {
                $schedule->command('capell:social-feeds:sync --all')
                    ->hourly()
                    ->withoutOverlapping();
            });
        }
    }

    private function registerAgentBridgeIntegration(): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/agent-bridge')) {
            return;
        }

        SocialFeedsAgentBridgeCapabilityProvider::register($this->app);
    }
}
