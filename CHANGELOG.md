# Changelog

## Unreleased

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
