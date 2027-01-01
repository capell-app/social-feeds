# Social Feeds

<!-- prettier-ignore-start -->

Visitors to your site see your latest Bluesky posts, YouTube uploads or Instagram posts on the page, without an editor copying them across. Any other site that lists its latest posts at a web address works too. They appear as a grid of cards or as a list.

Bluesky needs only the account's handle, YouTube a channel ID and an API key, and Instagram a long-lived access token from a professional account. For other sites an editor pastes the web address into a connection. A connection belongs to one site, and one without a site never shows on a page. A button on each connection gets the latest posts, and an hourly fetch stays off until a developer turns it on. The Instagram token lasts 60 days and is renewed by itself in its last 14. A post stays on the page after its source removes it, until 200 newer posts replace it.

Visitors read the saved copy, and their browsers never contact the source for the text. A photo or video shows as a link to the original site, and nothing loads from there until someone clicks. Editors can pin or hide a post and block words. Add the block to a page, choose the layout and how many to show, and visitors see your newest posts there.

## What it does

Social Feeds fetches posts into a site-scoped local cache and supplies a **Social feed** Block Library block. Bluesky (public author feed), YouTube (Data API, channel uploads) and Instagram (Graph API, with a long-lived access token that is renewed before it expires) use their own interfaces. The TikTok, Facebook, LinkedIn and X labels use an RSS or Atom `feed_url`; they are not native API, account, OAuth or webhook integrations.

## Setup requirements

Install Block Library first, run the Social Feeds migrations, and keep a working cURL-based HTTP client. Feed fetching requires cURL host pinning so DNS validation cannot be bypassed between validation and connection.

Scheduled syncing is disabled by default. Set `CAPELL_SOCIAL_FEEDS_SYNC_SCHEDULE_ENABLED=true` and keep Laravel's scheduler running to execute `capell:social-feeds:sync --all` hourly with overlap protection. The command processes Connected and Error feeds serially in the scheduler process; it does not dispatch queue jobs, so a failed feed is tried again on the next run without anyone retrying it by hand. The command exits with a failure status when any connection fails, and prints how many did. Manual **Sync now** also fetches in the admin request. Transient HTTP requests can retry within a sync according to the HTTP retry configuration. Instagram tokens are renewed once they are within `CAPELL_SOCIAL_FEEDS_TOKEN_REFRESH_DAYS` (14 by default) of expiring. Whether or not hourly syncing is on, a daily `capell:social-feeds:renew-credentials` run renews any access token inside its renewal window, so an Instagram connection does not lapse after about 60 days when nobody presses Sync now. It syncs only the connections it renews.

The connection and item resources use the generated Social Feed permissions and apply assigned-site query scopes. Global administrators bypass the policy checks. The create form offers a Site selector limited to the sites the editor can reach. The database still permits a null site, for example on a connection created by a developer, and a null-site connection can sync but will not render on a site because public lookup requires the current site.

## Configure a feed

Open **Grow > Social feeds > Social feed connections**, create a connection, select a provider, choose the Site, set Status to **Connected**, and fill in the fields for that provider. Bluesky needs a handle or DID, YouTube needs an API key and channel ID, and Instagram needs an access token. TikTok, Facebook, LinkedIn and X need an absolute HTTP(S) Feed URL. Credentials are encrypted at rest and never shown in the admin after saving, but users allowed to update a connection should still be treated as credential administrators.

If Instagram rejects a token, the connection moves to Error, shows **Needs attention**, and each user allowed to update it receives one notification in the admin. The sync schedule leaves it alone until its credentials change; save a new token and the next sync tries again. A fingerprint of the credentials (an HMAC-SHA256 keyed with the application key, held in a hidden column) is how an unchanged save is told from a changed one. It is never displayed, logged or exported.

Private, reserved, loopback, and unresolvable targets are blocked by default. The fetch pins the validated IP, uses three-second connect and ten-second response timeouts by default, and does not follow redirects. A legitimate feed that redirects must be configured with its final public URL. Enabling `allow_private_feed_urls` weakens the server-side request boundary and should only be done for a controlled deployment.

Use **Sync now**, then inspect Item count, Last synced, Sync status, and Last sync error. A configuration exception such as a missing URL or blocked host marks the connection Error and stores a credential-redacted error. Correct and save the configuration, then select **Retry failed sync**, or wait for the next scheduled run, which also retries Error connections. A successful sync restores Connected and clears the error. Manual sync requires update permission for the connection and its site. Disconnected and Pending connections cannot be synced until they are deliberately connected.

HTTP non-success responses, redirects, missing URLs, malformed XML and unexpected XML documents produce a failed sync. Existing cached items and the last successful sync time remain available. A valid RSS or Atom feed with no items is a successful empty result. The admin notification distinguishes failure from success even when both return zero items.

Diagnostics treats a Connected feed as stale when it has never synced or its Last synced time exceeds `CAPELL_SOCIAL_FEEDS_STALE_SYNC_MINUTES` (180 minutes by default). Run the command directly to reproduce a problem, and it exits with a failure status when any connection fails; the error is also recorded on each connection.

## Cached items and retention

Open **Grow > Social feeds > Cached social feed items** to inspect stored text, author, date, permalink, and provider. Editors with update permission can **Pin** a post, which keeps it first in the block, or **Hide** it, which removes it from the page immediately. Hidden and pinned posts survive later syncs. A connection's **Blocked words** list leaves out any post containing one of the words, ignoring case; the check runs when the block is rendered, so a change takes effect without a new sync. Items cannot be edited or deleted from the admin.

Items are upserted by connection and external ID. A successful feed response does not delete an item merely because it disappeared upstream. Count-based pruning runs only after at least one post is upserted and keeps the newest 200 items per connection by default (`CAPELL_SOCIAL_FEEDS_RETENTION_ITEMS`). A pinned item is kept however old it gets. Empty and failed refreshes do not prune. To remove an unsuitable cached post immediately, hide it; changing the upstream feed alone may leave the old item visible.

Deleting a connection cascades to its cached items and associated OAuth-state rows. The OAuth-state table is schema groundwork only: this package ships no OAuth route or state cleanup schedule, and Instagram tokens are pasted in rather than obtained through a sign-in flow. There is no age-based retention for connections, errors, metadata, or OAuth states.

Feed credentials are encrypted, but connection metadata/errors and cached item text, author, URLs, raw provider data, and timestamps are plaintext. Protect database, logs, backups, and admin access. Social Feeds does not contribute a Privacy Centre exporter or eraser.

## Add the public block

Add the **Social feed** block to a page. Choose a **Connection** or leave it empty to mix the posts of every connection of the site, then the **Number of posts**, the **Layout** (**Grid** or **List**), the columns of a grid, and whether the text, the author, the date and a link to pictures and videos show. A stored layout of another name shows as the grid. Only connections of the page's own site are offered and accepted, and public lookup is restricted to the current site as well. The configured limit is bounded by package config (48 by default).

Public rendering uses prepared cached fields and includes no third-party embed JavaScript or connection credentials. It escapes feed text and only keeps absolute HTTP(S) public links/media URLs. When **Link to pictures and videos** is on, the block shows a link to the post on the provider's site in place of the image. It loads no image from the provider, so visitors send the provider nothing until they follow that link.

Rendered feed data is cached for 60 seconds by default. A sync that brings a new or changed post, pinning or hiding a post, changing a connection's blocked words or site, and deleting a connection all clear that data and the stored pages of the site. A sync that brings nothing new leaves the stored pages alone. Set `CAPELL_SOCIAL_FEEDS_RENDER_CACHE_TTL_SECONDS=0` to disable the data cache.

For integrations, `SyncSocialFeedConnectionAction::run()` retains its integer count contract and does not retry Error connections. Use `resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: true)` for an explicit permitted retry and inspect the returned `SocialFeedSyncResultData` outcome (`Succeeded`, `Failed` or `Skipped`) and count. Authorise the caller before invoking a retry; scheduled or trusted service callers retain their existing boundary.

---

For how to use Social Feeds, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
