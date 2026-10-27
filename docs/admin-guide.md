# Using Social Feeds

This guide is for editors who show cached social posts on the site and owners deciding which RSS-compatible feeds to use. Every step uses the labels you see on screen.

## Using Social Feeds (editor how-to)

### How to add and sync a feed

1. Open **Growth > Social feed connections**.
2. Create a connection, give it a name, choose the provider, and enter its **Feed URL**.
3. Use an RSS or Atom URL. Providers named after social networks use this same RSS-compatible URL path today; they do not connect a native account or start OAuth.
4. Save the connection, then use **Sync now** to fetch and cache its items.

### How to choose what shows and embed it

1. Edit the page where you want the feed.
2. Add the **Social feed** block.
3. Choose the connection or provider and set the item limit.
4. Save the page.

### How to check a feed is producing items

1. Open **Growth > Social feed connections** and select the connection.
2. Use **Sync now** to pull the latest posts.
3. Check the **Sync status**, **Last synced**, and any **Last sync error**, then confirm posts appear in **Growth > Cached social feed items**.

![An administrator verifies an RSS feed is connected and producing cached social feed items.](screenshots/social-feed-rss-sync.png)

### How to repair a feed that stopped syncing

1. Open **Growth > Social feed connections** and edit the connection.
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

| Role       | First useful screen                   |
| ---------- | ------------------------------------- |
| Editor     | The **Social feed** block on the page |
| Site owner | **Growth > Social feed connections**  |

## Troubleshooting for editors

| What you see               | What it means                                                | What to do                                                                                               |
| -------------------------- | ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------- |
| The feed is empty          | No posts have been cached yet, or the last sync failed       | Use **Sync now**, then check **Last sync error** and the configured **Feed URL**                         |
| The feed stopped updating  | The feed URL is unavailable or scheduled sync is not enabled | Correct the URL and use **Sync now**; ask your developer to enable the optional scheduled sync if needed |
| Too many posts on the page | The post count is high                                       | Lower how many posts the widget shows                                                                    |
