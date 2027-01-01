# ArtisanPack UI Google Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.3.1] - 2026-12-31

### Fixed

- **Broker `/authorize` links are signed with the derived key** ([#23](https://github.com/ArtisanPack-UI/google/issues/23)). `BrokerCredentials::signingKey()` returned the SHA-256 of the site secret's plain part, which is the hash a broker stores at rest; brokers now refuse it, so every connect attempt failed with a 403. The key is now `hash_hmac( 'sha256', 'jmwd-workshop:oauth-authorize', <plain part> )` (`BrokerCredentials::SIGNING_KEY_LABEL`). Sites registered with a broker before it switched to the derived key need a new site secret from the broker.
- **Incremental consent through a broker keeps earlier scopes** ([#23](https://github.com/ArtisanPack-UI/google/issues/23)). The broker doesn't send `include_granted_scopes`, so `OAuthManager::reauthorizationUrl()` asking for only the missing scopes left the connection with just those. In broker mode it now asks for the granted scopes plus the registry's. Direct mode is unchanged.
- **Concurrent refreshes no longer disconnect a working connection** ([#23](https://github.com/ArtisanPack-UI/google/issues/23)). `TokenManager::refresh()` now holds a per-connection cache lock and reuses a token another process already refreshed. The broker's `409 refresh_superseded` (a refresh token rotated by a concurrent request moments ago) never disconnects: the connection's newer token is used, or a `TokenRefreshException` is thrown. A refresh that waits over 10 seconds for the lock throws `refresh_in_progress`.

### Changed

- **Disconnecting deletes the stored tokens.** `GoogleConnection::markDisconnected()` now clears `access_token`, `refresh_token` and `expires_at`, and a migration does the same for connections that are already disconnected. Run `php artisan migrate` after updating. The grant at Google isn't revoked, as before; to revoke it, call Google's revoke endpoint before `markDisconnected()`.
- **`GoogleConnection` hides its tokens from arrays and JSON.** `access_token` and `refresh_token` are in `$hidden`, so `toArray()` and `toJson()` leave them out. Reading them as attributes works as before.
- A refresh re-checks the connection after waiting for the lock, and again in the same locked transaction that saves the new tokens, so one that was disconnected in the meantime stays disconnected.

### Security

- **The callback checks state before flashing an error** ([#23](https://github.com/ArtisanPack-UI/google/issues/23)). `GoogleAuthController::callback()` flashed any `error` (and a trusted `renew_url`) from the query string. It now checks the state with the new `OAuthManager::abandonCallback()` and flashes a generic error unless the callback carries the session's state. A callback with another state leaves the flow in the session alone.

## [1.3.0] - 2026-10-03

### Security

- **Broker `renew_url` trust check rejects parser-ambiguous URLs** ([#20](https://github.com/ArtisanPack-UI/google/issues/20)). `BrokerClient::isTrustedRenewUrl()` (and `OAuthManager::isTrustedRenewUrl()`, which wraps it) compared the host from PHP's `parse_url()` with the broker host, but PHP and browsers disagree on some URLs: `https://evil.test\@broker.test/renew` parses to `broker.test` in PHP and opens `evil.test` in a browser. A forged `renew_url` like this on the callback query string was flashed as `google.renew_url` and rendered as a "Renew license" link pointing off the broker. URLs containing a backslash, whitespace or a control character, URLs `parse_url()` can't parse, and URLs with userinfo are now rejected before the scheme and host checks. Callback state checks were not affected.

### Documentation

- The [Broker Mode](docs/broker-mode.md) security notes, the [Callback](docs/oauth/callback.md) guide and the `BrokerClient` API reference describe the stricter `renew_url` check.

## [1.2.0] - 2026-10-02

### Added

- **Stateless relay primitives** for OAuth brokers ([#17](https://github.com/ArtisanPack-UI/google/issues/17)). `Google::client( ?GoogleCredentials )` returns a `GoogleClient` built from runtime credentials (or the configured driver) that never touches the session or database: `authorizationUrl()` takes the caller's `state`, scopes, extra parameters and an optional PKCE verifier; `exchangeCode()` and `refresh()` return a `TokenResponse` value object (access/refresh token, expiry, granted scopes, id_token, account ID/email/name). `refresh()` takes a raw refresh-token string and keeps it when Google does not rotate it. `TokenResponse::toArray()` renders the broker's wire shape.
- **Broker client mode** (`GOOGLE_OAUTH_MODE=broker`). Connect, callback and refresh run through an OAuth broker using only `google.broker.url`, `site_id` and `site_secret` — no Google client secret on the site. Signed `/authorize` links, one-time code exchange at `/token`, refreshes at `/refresh`, and incremental consent via `scopes=`. Broker credentials can be supplied at runtime through the `ap.google.broker.credentials` filter. `Google::broker()` and `Google::usesBroker()` expose the client and mode. The broker URL must be HTTPS (plain HTTP is accepted only for `localhost`, `*.localhost`, `*.test` and loopback hosts) since the site secret travels as a bearer token.
- `LicenseExpiredException` (extends `TokenRefreshException`) for the broker's `402 license_expired` refresh response, carrying `getRenewUrl()`. The connection stays connected, unlike a revoked grant. The callback flashes a broker-host `renew_url` as `google.renew_url`, and the Livewire connection manager links to it.
- `OAuthException` and `TokenRefreshException` now expose the OAuth error code via `getError()`.

### Changed

- `OAuthManager::handleCallback()` and `TokenManager::refresh()` are now thin wrappers that run the stateless primitives and then persist to `GoogleConnection`. Behavior in the default `direct` mode is unchanged.

### Documentation

- New [Broker Mode](docs/broker-mode.md) and [Stateless Client](docs/stateless-client.md) guides, plus API reference pages for `GoogleClient` / `GoogleCredentials`, `TokenResponse`, and `BrokerClient` / `BrokerCredentials`. The configuration, environment-variable, OAuth, token, exception, Livewire and FAQ pages cover the new `mode` / `broker` settings, the `ap.google.broker.credentials` filter, and the license-expired flow.

## [1.1.0] - 2026-09-05

### Changed

- **Dropped Laravel 10 support.** `illuminate/*` constraints narrowed to `^11.0|^12.0|^13.0`. The package's Eloquent models use the `casts()` method (Laravel 11+), which silently no-ops on Laravel 10, so the previously advertised `^10.0` was never actually usable ([#14](https://github.com/ArtisanPack-UI/google/issues/14)).

## [1.0.0] - 2026-07-10

Initial release of the shared Google OAuth2 authentication, token storage/refresh, and scope management layer that powers every ArtisanPack UI Google service integration.

### Added

- **OAuth2 authorization-code + PKCE flow** — `OAuthManager` builds the Google consent URL, verifies `state` with `hash_equals`, exchanges the code, and extracts identity claims from the returned `id_token`. Five web routes ship mounted under the configurable `google/auth` prefix: `connect`, `callback`, `reauthorize`, `disconnect`, and `status`.
- **Encrypted token storage** — `GoogleConnection` Eloquent model with `encrypted` casts on `access_token` and `refresh_token`, JSON `scopes`, `datetime` `expires_at`, `connected` / `disconnected` status, and `disconnect_reason` for post-mortem visibility. One row per user, uniquely indexed on `user_id`.
- **Transparent token refresh** — `TokenManager::getValidAccessToken()` refreshes proactively 60 seconds before the stored token expires. Auto-marks the connection disconnected on `invalid_grant` or missing refresh token; preserves existing refresh tokens across incremental-consent regrants.
- **Scope registry** — `ScopeRegistry` unions a baseline (`openid`, `userinfo.email`, `userinfo.profile`) with imperative registrations and every callback hooked to the `ap.google.scopes` filter. Supports incremental consent via `missing()` and `hasAllRequired()` — service packages register scopes once, users see a single consent screen for the union.
- **Three credential drivers** behind the `ConfigurationRepository` contract:
  - `config` (default) — reads from `config/google.php` / `.env`. Read-only.
  - `database` — stores in the `google_configurations` table; client secret encrypted with `APP_KEY`.
  - `cms` — delegates to the `artisanpack-ui/cms-framework` Settings module; client secret encrypted at sanitize time so operator writes through the CMS UI and programmatic writes both persist the same ciphertext shape.
- **Connection-management UI** — three interchangeable components backed by the same routes and JSON status endpoint:
  - Livewire — `<livewire:google-connection-manager />`, auto-registered when Livewire is installed.
  - React — source under `resources/js/react/`, plus a shared TypeScript API client and label bundle for i18n.
  - Vue 3 — source under `resources/js/vue/`, mirroring the React component.
  - All three delegate view-model rules to `ConnectionState` so they can never drift.
- **Publishable assets** — `google-config`, `google-migrations`, `google-views`, `google-js` publish tags.
- **Comprehensive documentation** under `/docs` covering installation, credential drivers, OAuth flow, scopes, tokens, connection model, connection UI, API reference, testing patterns, and FAQ.
- **Laravel 10, 11, 12, and 13 support** via widened `illuminate/*` constraints.
- **CI matrix** — PHP/Laravel test matrix, lint, and release workflows via `.github/workflows/`.

### Security

- CSRF-defended OAuth flow via cryptographically random `state` (40 chars) compared with `hash_equals`.
- PKCE with S256 challenge on every authorize request — intercepted redirects can't be exchanged without the verifier stashed server-side.
- `access_type=offline` + `prompt=consent` on every authorize request to guarantee a fresh refresh token.
- All session values used by the flow (`state`, `code_verifier`, `user_id`) are pulled and cleared on callback, so replays fail closed.
- Client secret encryption in the `database` and `cms` drivers; `APP_KEY` rotation without re-encryption logs a warning and reports the driver as unconfigured rather than silently 500ing.
