# Using Social Feeds

This guide is for editors who show cached social posts on the site and owners deciding which feeds to use. Every step uses the labels you see on screen.

## Using Social Feeds (editor how-to)

### How to add and sync a feed

1. Open **Grow > Social feeds > Social feed connections**.
2. Create a connection, give it a name, and choose the provider.
3. Fill in the fields shown for that provider: a handle for Bluesky, an API key and channel ID for YouTube, an access token for Instagram, or an RSS or Atom **Feed URL** for TikTok, Facebook, LinkedIn and X. None of them starts a sign-in flow.
4. Save the connection, then use **Sync now** to fetch and cache its items.

### How to choose what shows and embed it

1. Edit the page where you want the feed.
2. Add the **Social feed** block.
3. Choose the **Connection**, or leave it empty to mix the posts of every connection of the site.
4. Set the **Number of posts** and choose the **Layout**: **Grid** or **List**.
5. Save the page.

### How to pin, hide or filter posts

1. Open **Grow > Social feeds > Cached social feed items**.
2. Use **Pin to top** to keep a post first in the block, or **Hide from page** to remove it from the page straight away. Use the same action again to undo it.
3. To filter by word, edit the connection and add **Blocked words**. Posts containing any of them are left out, whatever their case.

### How to check a feed is producing items

1. Open **Grow > Social feeds > Social feed connections** and select the connection.
2. Use **Sync now** to pull the latest posts.
3. Check the **Sync status**, **Last synced**, and any **Last sync error**, then confirm posts appear in **Grow > Social feeds > Cached social feed items**.

![An administrator verifies an RSS feed is connected and producing cached social feed items.](screenshots/social-feed-rss-sync.png)

### How to repair a feed that stopped syncing

1. Open **Grow > Social feeds > Social feed connections** and edit the connection.
2. Check the selected provider and **Feed URL**, then save any correction.
3. Select **Retry failed sync** for an Error connection, or **Sync now** for a Connected one. A failed result displays a failure notice and retains **Last sync error**. A successful retry restores Connected and clears the error. Disconnected and Pending connections must be deliberately connected before syncing.

## Rolling out Social Feeds (for owners)

### Turn on first

- One active feed. Add the RSS or Atom URL you update most and confirm it produces cached items before adding others.

### Add when needed

| Need                    | Enable                                 |
| ----------------------- | -------------------------------------- |
| Show more than one feed | Additional **Social feed connections** |
| Keep the page tidy      | A small post count per feed            |

### Don't enable yet

- Don't add feeds you rarely update. An empty or stale cached feed looks worse than none.

### Who does what

| Role       | First useful screen                               |
| ---------- | ------------------------------------------------- |
| Editor     | The **Social feed** block on the page             |
| Site owner | **Grow > Social feeds > Social feed connections** |

## Troubleshooting for editors

| What you see               | What it means                                                | What to do                                                                                               |
| -------------------------- | ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------- |
| The feed is empty          | No posts have been cached yet, or the last sync failed       | Use **Sync now**, then check **Last sync error** and the configured **Feed URL**                         |
| The feed stopped updating  | The feed URL is unavailable or scheduled sync is not enabled | Correct the URL and use **Sync now**; ask your developer to enable the optional scheduled sync if needed |
| Too many posts on the page | The post count is high                                       | Lower the **Number of posts** in the block                                                               |

## Response and media boundaries

Feed responses are capped at 2 MiB by default, including bytes received without a trustworthy Content-Length. `capell-social-feeds.max_response_bytes` must be a positive integer. Media, thumbnail, avatar and post links must be absolute HTTP or HTTPS URLs without credentials. A sync refreshes cached render variants for its site.

A picture or video appears as a link. It makes no image request to the provider; choosing the link opens that provider's site. A stored consent choice does not automatically load images. Bluesky, YouTube and Instagram use their own interfaces and Instagram tokens are renewed before they expire; if a token is rejected the connection shows **Needs attention** and you must paste a new one. TikTok, Facebook, LinkedIn and X remain RSS addresses.
