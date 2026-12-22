# Changelog

All notable changes follow [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.1] - 2026-12-22

### Fixed

- Post-login redirects now stay on the local application origin, including rejection of protocol-relative intended URLs.
- Failed access-token refresh on an expired session fails closed as unauthenticated instead of raising a server error.
- The package no longer rebinds the host application's PSR-18 HTTP client or PSR-17 factories.
- The modified ID token signature test now tampers a signature character that always changes the signed bytes.

### Added

- Display language selection for package messages in English, Pashto, Dari, Russian, and Simplified Chinese, using the host locale when it is one of those five and English otherwise.

## [0.1.0] - 2026-11-29

### Added

- Laravel 11/12 service provider, auto-discovered facade, publishable configuration, and account-link migration.
- Login, callback, and POST logout routes with throttling and the host application's `web` middleware.
- Authorization code flow through the official generic PHP SDK with exact redirect matching, one-time state, nonce, scopes, and S256 PKCE.
- Session-backed authorization transactions and token management, including refresh rotation and UserInfo subject binding.
- `(issuer, sub)` account linking with no email-only account merge; explicit application provisioning for new users.
- `AlefId` service/facade methods for login, callback, user, tokens, access-token refresh, profile, and logout.
- `alef-id.auth` middleware and generic, non-sensitive callback errors.
- Unit, feature, and security tests using Orchestra Testbench and local HTTP fixtures.

### Verification

- Live integration was not run.
