# Social Feeds

<!-- prettier-ignore-start -->

## What it does

Social Feeds fetches RSS or Atom documents into a site-scoped local cache and supplies a **Social feed** Block Library block. The TikTok, YouTube, Bluesky, Instagram, Facebook, LinkedIn, and X labels currently use the same RSS-compatible `feed_url` path; they are not native API, account, OAuth, or webhook integrations.

## Setup requirements

Install Block Library first, run the Social Feeds migrations, and keep a working cURL-based HTTP client. Feed fetching requires cURL host pinning so DNS validation cannot be bypassed between validation and connection.

Scheduled syncing is disabled by default. Set `CAPELL_SOCIAL_FEEDS_SYNC_SCHEDULE_ENABLED=true` and keep Laravel's scheduler running to execute `capell:social-feeds:sync --all` hourly with overlap protection. The command processes Connected feeds serially in the scheduler process; it does not dispatch queue jobs. Manual **Sync now** also fetches in the admin request. Connections in Error are not automatically retried, and neither path uses a failed-job queue. Transient HTTP requests can retry within a sync according to the HTTP retry configuration.

The connection and item resources use the generated Social Feed permissions and apply assigned-site query scopes. Global administrators bypass the policy checks. The create form accepts a numeric Site ID rather than an assigned-site selector and the database permits a null site, so grant `Create:SocialFeedConnection` only to trusted roles and verify the ID before saving. A null-site connection can sync but will not render on a site because public lookup requires the current site's ID.

## Configure a feed

Open **Growth > Social feed connections**, create a connection, select a provider label, enter the intended Site ID, set Status to **Connected**, and provide an absolute HTTP(S) Feed URL. The built-in non-RSS provider labels still require that URL. Their API key and Key fields are currently ignored; entering them does not enable native provider access. Credentials are encrypted at rest, but users allowed to update a connection should still be treated as credential administrators.

Private, reserved, loopback, and unresolvable targets are blocked by default. The fetch pins the validated IP, uses three-second connect and ten-second response timeouts by default, and does not follow redirects. A legitimate feed that redirects must be configured with its final public URL. Enabling `allow_private_feed_urls` weakens the server-side request boundary and should only be done for a controlled deployment.

Use **Sync now**, then inspect Item count, Last synced, Sync status, and Last sync error. A configuration exception such as a missing URL or blocked host marks the connection Error and stores a credential-redacted error. Correct and save the configuration, then select **Retry failed sync**. A successful retry restores Connected and clears the error; scheduled `--all` still only selects Connected records. Manual sync requires update permission for the connection and its site. Disconnected and Pending connections cannot be synced until they are deliberately connected.

HTTP non-success responses, redirects, missing URLs, malformed XML and unexpected XML documents produce a failed sync. Existing cached items and the last successful sync time remain available. A valid RSS or Atom feed with no items is a successful empty result. The admin notification distinguishes failure from success even when both return zero items.

Diagnostics treats a Connected feed as stale when it has never synced or its Last synced time exceeds `CAPELL_SOCIAL_FEEDS_STALE_SYNC_MINUTES` (180 minutes by default). Run the command directly to reproduce a problem, but remember that it also returns success after individual feed failures because those errors are recorded on each connection.

## Cached items and retention

Open **Growth > Cached social feed items** to inspect stored text, author, date, permalink, and provider. This resource is read-only; the package has no per-item approve, hide, edit, or delete workflow.

Items are upserted by connection and external ID. A successful feed response does not delete an item merely because it disappeared upstream. Count-based pruning runs only after at least one post is upserted and keeps the newest 200 items per connection by default (`CAPELL_SOCIAL_FEEDS_RETENTION_ITEMS`). Empty and failed refreshes do not prune. To remove an unsuitable cached post immediately, remove the connection or use a controlled database/integration process; changing the upstream feed alone may leave the old item visible.

Deleting a connection cascades to its cached items and associated OAuth-state rows. The OAuth-state table is schema groundwork only: this package ships no OAuth route or state cleanup schedule. There is no age-based retention for connections, errors, metadata, or OAuth states.

Feed credentials are encrypted, but connection metadata/errors and cached item text, author, URLs, raw provider data, and timestamps are plaintext. Protect database, logs, backups, and admin access. Social Feeds does not contribute a Privacy Centre exporter or eraser.

## Add the public block

Add **Social feed** through Block Library and choose a layout, item limit, source connection/provider, caption/author/date/media visibility, and empty-state behaviour. Public lookup is restricted to the current site even if a block contains another site's connection ID. The configured limit is bounded by package config (48 by default).

Public rendering uses prepared cached fields and includes no third-party embed JavaScript or connection credentials. It escapes feed text and only keeps absolute HTTP(S) public links/media URLs. However, when **Show media** is enabled, the visitor's browser loads the cached remote image URL directly, so that host can receive the visitor's IP address and request metadata. Disable media or add an approved image proxy/local-copy integration when direct third-party requests are not acceptable.

Rendered feed data is cached for 60 seconds by default. Syncing, deleting, or pruning items does not explicitly invalidate those entries, so a public block can show the previous result until that TTL expires. Set `CAPELL_SOCIAL_FEEDS_RENDER_CACHE_TTL_SECONDS=0` to disable this cache when immediate changes are more important than repeated-query reduction.

For integrations, `SyncSocialFeedConnectionAction::run()` retains its integer count contract and does not retry Error connections. Use `resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: true)` for an explicit permitted retry and inspect the returned `SocialFeedSyncResultData` outcome (`Succeeded`, `Failed` or `Skipped`) and count. Authorise the caller before invoking a retry; scheduled or trusted service callers retain their existing boundary.

---

For how to use Social Feeds, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
