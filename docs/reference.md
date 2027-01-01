# Social Feeds reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/social-feeds`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Social Feeds is an **Available** Capell package in the **Capell Marketing & Growth** product group. It ships as `capell-app/social-feeds` and extends these surfaces: admin, frontend, console.

- Status: Available
- Tier: free
- Bundle: marketing-growth
- Composer package: `capell-app/social-feeds`
- Namespace: `Capell\SocialFeeds`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\SocialFeeds\Providers\MigrationMetadataServiceProvider`
- `Capell\SocialFeeds\Providers\SocialFeedsServiceProvider`
- `Capell\SocialFeeds\Providers\AdminServiceProvider`
- `AbstractConfiguredProvider`
- `BlueskyFeedProvider`
- `FacebookFeedProvider`
- `InstagramFeedProvider`
- `LinkedInFeedProvider`
- `RssFeedProvider`
- `TikTokFeedProvider`
- `XFeedProvider`
- `YouTubeFeedProvider`

### Config files

- `packages/social-feeds/config/capell-social-feeds.php`

### Migrations

- `packages/social-feeds/database/migrations/2026_06_04_000001_create_social_feed_connections_table.php`
- `packages/social-feeds/database/migrations/2026_06_04_000002_create_social_feed_items_table.php`
- `packages/social-feeds/database/migrations/2026_06_04_000003_create_social_feed_oauth_states_table.php`
- `packages/social-feeds/database/migrations/2026_07_09_000001_add_render_index_to_social_feed_items_table.php`
- `packages/social-feeds/database/migrations/2026_10_04_000001_remove_implicit_timestamp_updates_from_social_feeds.php`
- `packages/social-feeds/database/migrations/2026_11_15_000001_add_moderation_to_social_feeds.php`
- `packages/social-feeds/database/migrations/2026_12_30_000010_index_the_columns_social_feeds_looks_up.php`

### Models

- `SocialFeedConnection`
- `SocialFeedItem`
- `SocialFeedOAuthState`

### Filament classes

- `SocialFeedBuilderBlock`
- `SocialFeedsCluster`
- `CreateSocialFeedConnection`
- `EditSocialFeedConnection`
- `ListSocialFeedConnections`
- `SocialFeedConnectionResource`
- `ListSocialFeedItems`
- `SocialFeedItemResource`

### Policies

- `AbstractSocialFeedsResourcePolicy`
- `SocialFeedConnectionPolicy`
- `SocialFeedItemPolicy`

### Extension contracts

- `RefreshesSocialFeedCredentials`
- `SocialFeedHostResolver`
- `SocialFeedProvider`
- `SocialFeedProviderProvider`

### Actions

- `BuildSocialFeedAgentIslandAction`
- `FetchSocialFeedRenderDataAction`
- `HideSocialFeedItemAction`
- `InvalidateSocialFeedRenderCacheAction`
- `NotifySocialFeedReconnectRequiredAction`
- `PinSocialFeedItemAction`
- `PrepareSocialFeedBlocksAction`
- `RedactSocialFeedSyncErrorAction`
- `RefreshSocialFeedCredentialsAction`
- `RenewExpiringSocialFeedCredentialsAction`
- `ResolveSocialFeedConnectionOptionsAction`
- `SeedSocialFeedsScreenshotFixtureAction`
- `SyncSocialFeedConnectionAction`
- `SyncSocialFeedConnectionsAction`
- `UpsertSocialFeedItemsAction`

### Data objects

- `SocialFeedAgentIslandData`
- `SocialFeedPostData`
- `SocialFeedRenderData`
- `SocialFeedRenderItemData`
- `SocialFeedResponseLimitData`
- `SocialFeedSyncResultData`
- `SocialFeedSyncSummaryData`
- `SocialFeedWidgetConfigData`

### Command signatures

- `capell:social-feeds:renew-credentials`
- `capell:social-feeds:sync`

### Manifest action API

- `fetchRenderData: Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction`
- `syncConnection: Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction`
- `upsertItems: Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction`

### Scheduled commands

- `capell:social-feeds:renew-credentials (daily; package registered)`
- `capell:social-feeds:sync --all (package registered)`

### Console command classes

- `RenewSocialFeedCredentialsCommand`
- `SeedSocialFeedsScreenshotFixtureCommand`
- `SyncSocialFeedsCommand`

### Manifest contributions

- `admin-resource: Capell\SocialFeeds\Manifest\SocialFeedConnectionResourceContribution`
- `admin-resource: Capell\SocialFeeds\Manifest\SocialFeedItemResourceContribution`
- `agent-capability: Capell\SocialFeeds\Manifest\SocialFeedsAgentBridgeCapabilitiesContribution`
- `frontend-component: Capell\SocialFeeds\Manifest\SocialFeedWidgetContribution`
- `migration: Capell\SocialFeeds\Manifest\SocialFeedsMigrationsContribution`
- `model: Capell\SocialFeeds\Manifest\SocialFeedConnectionModelContribution`
- `model: Capell\SocialFeeds\Manifest\SocialFeedItemModelContribution`
- `scheduled-job: Capell\SocialFeeds\Manifest\SocialFeedsRenewCredentialsScheduleContribution`
- `scheduled-job: Capell\SocialFeeds\Manifest\SocialFeedsSyncScheduleContribution`

### Health checks

- `Capell\SocialFeeds\Health\SocialFeedsHealthCheck`

### Blade views

- `packages/social-feeds/resources/views/blocks/social-feed.blade.php`

### Cache tags

- `social-feeds`


## Data Model

- Required tables: `social_feed_connections`, `social_feed_items`, `social_feed_oauth_states`.
- Models: `SocialFeedConnection`, `SocialFeedItem`, `SocialFeedOAuthState`.
- Core record references in migrations: `sites via site_id`.
- Migration files: `2026_06_04_000001_create_social_feed_connections_table.php`, `2026_06_04_000002_create_social_feed_items_table.php`, `2026_06_04_000003_create_social_feed_oauth_states_table.php`, `2026_07_09_000001_add_render_index_to_social_feed_items_table.php`, `2026_10_04_000001_remove_implicit_timestamp_updates_from_social_feeds.php`, `2026_11_15_000001_add_moderation_to_social_feeds.php`, `2026_12_30_000010_index_the_columns_social_feeds_looks_up.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships and null-on-delete relationships; no timed pruning or retention schedule is declared in `capell.json`.

<!-- prettier-ignore-end -->
