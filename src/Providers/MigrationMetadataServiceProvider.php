<?php

declare(strict_types=1);

namespace Capell\SocialFeeds\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/social-feeds', __DIR__ . '/../../database/migrations', [
                '2026_06_04_000001_create_social_feed_connections_table' => 'social_feed_connections',
                '2026_06_04_000002_create_social_feed_items_table' => 'social_feed_items',
                '2026_06_04_000003_create_social_feed_oauth_states_table' => 'social_feed_oauth_states',
            ]);
        });
    }
}
