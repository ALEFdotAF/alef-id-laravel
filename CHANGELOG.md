# Changelog

All notable changes follow [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
