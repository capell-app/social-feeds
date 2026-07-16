# Social Feeds

<!-- prettier-ignore-start -->

## What it does for you

Social Feeds syncs approved RSS or Atom feeds into Capell and renders the cached posts on your site. Providers labelled as TikTok, YouTube, Bluesky, Instagram, Facebook, LinkedIn, or X currently use the same RSS-compatible feed URL workflow; they are not native account or OAuth integrations.

## Your screens

- **Social feed connections**: where you configure a provider, feed URL, connection status, and manual sync.
- **Cached social feed items**: a read-only list of the posts already stored for rendering.
- **Social feed**: the Block Library block that shows cached posts on a page.

## What you can do

- Add an RSS-compatible feed URL and sync it into local cached items.
- Review sync status, last synced time, and the most recent sync error.
- Choose the connection, provider, and number of cached posts to show in a Social feed block.
- Enable the optional scheduled sync when your host is configured to run it.

## Where to find it

Open **Growth > Social feed connections** to configure and sync feeds. Open **Growth > Cached social feed items** to review the stored posts.

## Good to know

- Public pages read Capell's cached items; they do not load third-party social embed scripts.
- A feed URL must be reachable over HTTP(S); private network targets are blocked by default.
- If a sync fails, correct the feed URL or provider configuration and use **Sync now** again. There is no account reconnect or OAuth flow in this package.

---

For how to use Social Feeds, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
