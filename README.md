# Social Feeds

<!-- prettier-ignore-start -->

## What This Plugin Adds

Social Feeds is an **Available**, **Schema-owning** Capell package in the **Capell Marketing & Growth** product group. It ships as `capell-app/social-feeds` and extends these surfaces: admin, frontend, console.

Social Feeds adds provider-backed feed connections, scheduled item synchronization, and cached public widgets with list, slideshow, carousel, and paginated layouts.

Admins manage feed connections and synchronized items, then place the social-feed widget on a page. Visitors see cached posts without a live provider request during page rendering.

Evidence: [`src/Contracts/SocialFeedProvider.php`](src/Contracts/SocialFeedProvider.php), [`src/Actions/SyncSocialFeedConnectionAction.php`](src/Actions/SyncSocialFeedConnectionAction.php), [`src/Blocks/SocialFeedBlockRenderer.php`](src/Blocks/SocialFeedBlockRenderer.php), [`capell.json`](capell.json), [`tests/Feature/Admin/SocialFeedsAdminSurfaceTest.php`](tests/Feature/Admin/SocialFeedsAdminSurfaceTest.php), [`src/Actions/FetchSocialFeedRenderDataAction.php`](src/Actions/FetchSocialFeedRenderDataAction.php), [`tests/Feature/SocialFeedBlockRenderTest.php`](tests/Feature/SocialFeedBlockRenderTest.php), [`docs/overview.admin.md`](docs/overview.admin.md).

Status details:

- Status: Available
- Tier: premium
- Bundle: marketing-growth
- Composer package: `capell-app/social-feeds`
- Namespace: `Capell\SocialFeeds`
- Theme key: not applicable

## Why It Matters

**For developers:** The provider registry and typed feed data separate network retrieval from synchronization and public rendering.

**For teams:** Editors can reuse recent social posts on site pages and reconnect or re-sync a feed when updates stop arriving.

Evidence: [`src/Support/SocialFeedProviderRegistry.php`](src/Support/SocialFeedProviderRegistry.php), [`src/Data/SocialFeedPostData.php`](src/Data/SocialFeedPostData.php), [`src/Data/SocialFeedRenderData.php`](src/Data/SocialFeedRenderData.php), [`tests/Unit/SocialFeedProviderRegistryTest.php`](tests/Unit/SocialFeedProviderRegistryTest.php), [`docs/overview.admin.md`](docs/overview.admin.md), [`src/Actions/SyncSocialFeedConnectionsAction.php`](src/Actions/SyncSocialFeedConnectionsAction.php), [`tests/Feature/RssFeedSyncTest.php`](tests/Feature/RssFeedSyncTest.php).

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![Social feed carousel widget](docs/screenshots/social-feed-carousel-widget.png)

![RSS feed sync and cached items](docs/screenshots/social-feed-rss-sync.png)

- Social feed carousel widget (frontend, required evidence).
- RSS feed sync and cached items (admin, required evidence).
- Provider registry extension surface (shared, required evidence).
- Social feed connection setup (admin, supplementary evidence).
- Social feed empty public state (frontend, supplementary evidence).
- Social feed item moderation (admin, supplementary evidence).
- RSS feed sync and cached items with admin sidebar menu open (admin, supplementary evidence).

## Technical Shape

### Service providers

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

### Models

- `SocialFeedConnection`
- `SocialFeedItem`
- `SocialFeedOAuthState`

### Filament classes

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

- `SocialFeedHostResolver`
- `SocialFeedProvider`
- `SocialFeedProviderProvider`

### Actions

- `FetchSocialFeedRenderDataAction`
- `RedactSocialFeedSyncErrorAction`
- `SyncSocialFeedConnectionAction`
- `SyncSocialFeedConnectionsAction`
- `UpsertSocialFeedItemsAction`

### Data objects

- `ResolvedFeedEndpointData`
- `SocialFeedPostData`
- `SocialFeedRenderData`
- `SocialFeedRenderItemData`
- `SocialFeedWidgetConfigData`

### Command signatures

- `capell:social-feeds:sync`

### Manifest action API

- `fetchRenderData: Capell\SocialFeeds\Actions\FetchSocialFeedRenderDataAction`
- `syncConnection: Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction`
- `upsertItems: Capell\SocialFeeds\Actions\UpsertSocialFeedItemsAction`

### Scheduled commands

- `capell:social-feeds:sync --all (package registered)`

### Console command classes

- `SyncSocialFeedsCommand`

### Manifest contributions

- `admin-resource: Capell\SocialFeeds\Manifest\SocialFeedConnectionResourceContribution`
- `admin-resource: Capell\SocialFeeds\Manifest\SocialFeedItemResourceContribution`
- `frontend-component: Capell\SocialFeeds\Manifest\SocialFeedWidgetContribution`
- `model: Capell\SocialFeeds\Manifest\SocialFeedConnectionModelContribution`
- `model: Capell\SocialFeeds\Manifest\SocialFeedItemModelContribution`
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
- Migration files: `2026_06_04_000001_create_social_feed_connections_table.php`, `2026_06_04_000002_create_social_feed_items_table.php`, `2026_06_04_000003_create_social_feed_oauth_states_table.php`, `2026_07_09_000001_add_render_index_to_social_feed_items_table.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships and null-on-delete relationships; no timed pruning or retention schedule is declared in `capell.json`.

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/block-library`, `capell-app/core`.
- Admin navigation: declares `admin-resource: SocialFeedConnectionResourceContribution`, `admin-resource: SocialFeedItemResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: none declared.
- Permissions: `View:SocialFeedConnection`, `Create:SocialFeedConnection`, `Update:SocialFeedConnection`, `Delete:SocialFeedConnection`, `View:SocialFeedItem`; access also governed by package policies: `AbstractSocialFeedsResourcePolicy`, `SocialFeedConnectionPolicy`, `SocialFeedItemPolicy`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-social-feeds.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:social-feeds:sync --all (package registered)`.
- Cache tags: `social-feeds`.
- Commands: `capell:social-feeds:sync`.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`, `capell-app/block-library`, `capell-app/core`.
- Run migrations before opening package resources or public routes.
- Review package configuration before production-like verification: `config/capell-social-feeds.php`.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:social-feeds:sync --all (package registered)`.
- Keep public Blade and cached HTML free of authoring markers, model IDs, permissions, signed editor URLs, and lazy database queries.
- Custom write integrations must preserve invalidation for `social-feeds` cache tags.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |
| Public output leaks unexpected state | Render data, cache variation, or authoring boundary has regressed | Check public Blade, cache tags, and public-output safety tests | Move data loading out of Blade and rerun the package public-output tests |

## Quick Start

1. Install the package: `composer require capell-app/social-feeds`.
2. Open the package admin surface at `/screenshot-fixtures/social-feeds/rss-sync` and confirm Social Feeds is available.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-social-feeds.php`](config/capell-social-feeds.php).
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Block Library](../block-library/README.md).
- Focused tests: `vendor/bin/pest packages/social-feeds/tests --configuration=phpunit.xml`.

<!-- prettier-ignore-end -->
