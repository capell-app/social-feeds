# Social Feeds

<!-- prettier-ignore-start -->

Visitors to your site see your latest Bluesky posts, YouTube uploads or Instagram posts on the page, without an editor copying them across. Any other site that lists its latest posts at a web address works too. They appear as a list, slideshow, carousel or paginated set.

Bluesky needs only the account's handle, YouTube a channel ID and an API key, and Instagram a long-lived access token from a professional account. For other sites an editor pastes the web address into a connection. A connection belongs to one site, and one without a site never shows on a page. A button on each connection gets the latest posts, and an hourly fetch stays off until a developer turns it on. The Instagram token lapses after 60 days, and a fetch renews it only in its last 14. A post stays on the page after its source removes it, until 200 newer posts replace it.

Visitors read the saved copy, and their browsers never contact the source for the text. A photo or video shows as a link to the original site, and nothing loads from there until someone clicks. Editors can pin or hide a post and block words. Add the block to a page, choose the layout and how many to show, and visitors see your newest posts there.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/social-feeds).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/social-feeds).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.78`, `capell-app/block-library ^1.0`, `capell-app/core ^1.0.79`, `capell-app/frontend ^1.0`, `laravel/framework ^12.61.1|^13.12.0`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/social-feeds`.

## Quick Start

1. Install the package: `composer require capell-app/social-feeds`.
2. For Editors: Permission to manage Social feed connections, an RSS or Atom URL, and a page supporting the Social feed block.
3. Open `/admin/social-feeds/connections`. Create a connection using the feed URL and run Sync now. Add its Social feed block to a draft page and preview it.
4. Check the result: The connection has cached items and the preview renders those posts without fetching the provider during page rendering. Next: Check the sync schedule and publish the page explicitly when ready.

## For Developers

The provider registry and typed feed data separate network retrieval from synchronisation and public rendering.

## Configure

- **Configuration files:** `config/capell-social-feeds.php`.
- **Commands:** `php artisan capell:social-feeds:renew-credentials`, `php artisan capell:social-feeds:sync`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.78`, `capell-app/block-library ^1.0`, `capell-app/core ^1.0.79`, `capell-app/frontend ^1.0`.
- Run migrations before opening package resources or public routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:social-feeds:renew-credentials (daily; package registered)`, `capell:social-feeds:sync --all (package registered)`.
- Keep public Blade and cached HTML free of authoring markers, model IDs, permissions, signed editor URLs, and lazy database queries.
- Custom write integrations must preserve invalidation for `social-feeds` cache tags.

## Screens And Workflow

![Social feed carousel widget](docs/screenshots/social-feed-carousel-widget.png)

![RSS feed sync and cached items](docs/screenshots/social-feed-rss-sync.png)

- Social feed carousel widget (frontend).
- RSS feed sync and cached items (admin).
- Provider registry extension surface (shared).
- Social feed connection setup (admin).
- Social feed empty public state (frontend).
- RSS feed sync and cached items with admin sidebar menu open (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/block-library`, `capell-app/core`, `capell-app/frontend`.
- Admin navigation: declares `admin-resource: SocialFeedConnectionResourceContribution`, `admin-resource: SocialFeedItemResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: none declared.
- Permissions: `View:SocialFeedConnection`, `Create:SocialFeedConnection`, `Update:SocialFeedConnection`, `Delete:SocialFeedConnection`, `View:SocialFeedItem`, `Update:SocialFeedItem`; access also governed by package policies: `AbstractSocialFeedsResourcePolicy`, `SocialFeedConnectionPolicy`, `SocialFeedItemPolicy`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-social-feeds.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:social-feeds:renew-credentials (daily; package registered)`, `capell:social-feeds:sync --all (package registered)`.
- Cache tags: `social-feeds`.
- Commands: `capell:social-feeds:renew-credentials`, `capell:social-feeds:sync`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |
| Public output leaks unexpected state | Render data, cache variation, or authoring boundary has regressed | Check public Blade, cache tags, and public-output safety tests | Move data loading out of Blade and rerun the package public-output tests |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-social-feeds.php`](config/capell-social-feeds.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Block Library](../block-library/README.md), [Agent Bridge](../agent-bridge/README.md).

<!-- prettier-ignore-end -->
