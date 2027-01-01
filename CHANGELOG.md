# Changelog

## Unreleased

- A feed whose posts have no ID or address no longer adds them again at each fetch. Very long IDs and authors are taken in, and a sound file is not shown as a picture.
- The lists of connections and posts are in the language of the admin. A connection is chosen as connected or disconnected, a name that is taken gets an answer beside the field, and an address that moved, is unknown or is not allowed gives its reason.
- The description of a picture or video follows the language of the page.
- The Social feed block is offered in the page editor. It shows the posts as a grid of cards or as a list, with the look of the site's theme. A stored block with a slideshow, a carousel or pages shows as the grid. The settings for them (posts per page, autoplay, transition and picture shape) are gone.
- Hiding or pinning a post, changing the blocked words or the site of a connection, deleting a connection, and a fetch with new or changed posts make the stored pages of that site again. A pinned post stays however many newer posts arrive.
- An Instagram token works from the moment it is pasted and is renewed when Instagram allows it. When a network is away on the day of a renewal, the renewal is tried again the next day.
- When a network cannot be reached, the connection says so in plain words and the next fetch tries again.
- Editing a connection keeps its saved address, key or token. A saved key or token shows as saved, and its field can stay empty. A new connection asks for what its network needs.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
- The Agent Bridge command for feed status also keeps to the sites a token is limited to. Needs Agent Bridge 1.1.22 or later when Agent Bridge is installed.
- A social feed no longer breaks its page on the second view within a minute under Laravel's default cache setting (`cache.serializable_classes` set to `false`).
- Added the initial Social Feeds premium package.
- Added cached RSS / Atom sync, provider registry extensibility, built-in social provider keys, and the configurable Block Library widget.
- Added Marketplace extension contributions, overview docs, screenshot contract, committed preview assets, and manifest tests.
- Added feed URL-backed sync behaviour for the TikTok, Facebook, LinkedIn and X provider keys. These remain RSS or Atom addresses, not native integrations.
- Added native Bluesky, YouTube Data and Instagram Graph providers with their own credential fields.
- Added Instagram access-token renewal ahead of expiry, a reconnect state when credentials are rejected, and a one-time notification to users who can update the connection. A keyed hash of the credentials, kept in a hidden column, lets a changed credential be retried while an unchanged one is not.
- Added a daily `capell:social-feeds:renew-credentials` run so an Instagram connection renews before its token lapses even when the hourly fetch is off.
- Added pin, hide and blocked-word moderation of cached posts.
- Changed `capell:social-feeds:sync` to exit with a failure status when any connection fails, and to retry connections in Error on each scheduled run.
