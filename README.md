# ALEF ID Laravel SDK — `alefdotaf/alef-id-laravel` (0.1.1)

**Package:** `alefdotaf/alef-id-laravel` · **Version:** `0.1.1` · **Runtime:** Laravel 11 / 12, PHP 8.2+ · **License:** MIT

> **Status:** Local source and unit-test deliverable. Live ALEF ID interoperability, OIDC certification, and public package-registry publication are not claimed; see the verification and live-integration sections below.

## Package details

| Field | Value |
| --- | --- |
| Package | `alefdotaf/alef-id-laravel` |
| Version | `0.1.1` |
| Runtime | Laravel 11 / 12, PHP 8.2+ |
| Product | ALEF ID OAuth 2.0 / OpenID Connect |
| Repository | `https://github.com/ALEFdotAF/alef-id-laravel` |
| Brand and login elements | [`BRAND.md`](BRAND.md) |
| License | MIT |

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Account linking and provisioning](#account-linking-and-provisioning)
- [Usage](#usage)
- [Token and session security](#token-and-session-security)
- [Local development](#local-development)
- [Verification and limitations](#verification-and-limitations)

## Requirements

- PHP 8.2 or newer with JSON and OpenSSL
- Laravel 11 or 12
- A server-side Laravel session (database or Redis recommended)
- An ALEF ID client registered with the exact application callback URL

JWT/JWKS processing uses `firebase/php-jwt`; HTTP uses Guzzle and PSR interfaces. This package contains no custom JWT cryptography.

## Installation

```bash
composer require alefdotaf/alef-id-laravel:^0.1.1
php artisan vendor:publish --tag=alef-id-config
php artisan vendor:publish --tag=alef-id-migrations
php artisan migrate
```

Laravel package discovery registers `AlefIdServiceProvider` and the `AlefId` facade automatically.

Configure the application:

```dotenv
ALEF_ID_ISSUER=https://id.api.alef.af
ALEF_ID_CLIENT_ID=your-public-client-id
ALEF_ID_REDIRECT_URI=https://alef.af/alef-id/callback
ALEF_ID_POST_LOGOUT_REDIRECT_URI=https://alef.af/signed-out
ALEF_ID_SCOPES="openid profile email"
ALEF_ID_HOME=/dashboard
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
```

The redirect URI must exactly match the ALEF ID client registration, including scheme, host, port, path, and query. Use HTTPS in production. Leave `ALEF_ID_CLIENT_SECRET` **unset for public clients**. A confidential server-side client may set it through its secret manager/environment; never expose it to browser code or JavaScript. Local loopback HTTP issuers and callbacks require `ALEF_ID_ALLOW_INSECURE_HTTP=true`.

Display language for package messages uses the host application locale when it is English (`en`), Pashto (`ps`), Dari (`da`), Russian (`ru`), or Simplified Chinese (`zh-CN`). Any other host language falls back to English. The integrating application can set `ALEF_ID_LOCALE`, and the user can choose with `alef_locale`, `locale`, or `lang` on the login or callback request. Pashto and Dari are right-to-left; `AlefId::locale()->isRtl()` reports that for the host UI.

The default routes are:

| Method | URI | Name | Purpose |
| --- | --- | --- | --- |
| GET | `/alef-id/login` | `alef-id.login` | Start authorization with state, nonce, and S256 PKCE |
| GET | `/alef-id/callback` | `alef-id.callback` | Consume state once, exchange the code, and validate the ID token |
| POST | `/alef-id/logout` | `alef-id.logout` | Revoke available tokens, invalidate the local session, and optionally redirect to the provider logout |

The `web` middleware is applied by default. Keep CSRF protection enabled on logout. Login and callback are throttled to six requests per minute by default. Route paths, middleware, throttling, and route availability can be changed in `config/alef-id.php`.

## Account linking and provisioning

Accounts are linked only by the validated **`(issuer, sub)`** pair. Email is never used to find or merge an existing account. The `alef_id_accounts` migration enforces unique issuer/subject links and one ALEF ID subject per local user and issuer.

For an unlinked identity, sign-in proceeds only when one of these is true:

1. A local user is already authenticated; the validated identity is linked to that user.
2. The application configures an explicit provisioner.

Without either, sign-in fails closed with a generic error. To enable new local accounts, copy `examples/ProvisionAlefUser.php` into the application and set a cache-safe class string in `config/alef-id.php`:

```php
'provisioner' => App\AlefId\ProvisionAlefUser::class,
```

The example always creates a new user and generates an unknown random password. It does not look up by email. Applications with unique email constraints should handle duplicate provisioning as a failed sign-up, not as account merging. Applications with their own rules can instead provide any callable or invokable container class that receives validated claims and returns a persisted `Authenticatable` user.

## Usage

Start login from a link:

```blade
<a href="{{ route('alef-id.login') }}">Sign in with ALEF ID</a>
```

Protect application routes:

```php
Route::middleware(['web', 'alef-id.auth'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class);
});
```

The middleware requires a locally authenticated user, a linked identity matching the session token claims, and a usable access token. Local-password authentication alone does not pass this middleware. Intended redirect URLs omit the original query string so credentials cannot be copied into session redirect state.

Use the facade:

```php
use Alef\AlefId\Laravel\Facades\AlefId;

$user = AlefId::user();                 // ?Authenticatable
$tokens = AlefId::tokens();             // ?TokenSet
$accessToken = AlefId::accessToken();   // refreshes near expiry when possible
$refreshed = AlefId::refresh();         // explicitly rotate with the refresh token
$profile = AlefId::profile();           // ?UserInfo; subject must match the ID token
$logoutUrl = AlefId::logout();          // clears the local session; optional provider URL
```

For normal controller usage, inject `Alef\AlefId\Laravel\AlefId` directly instead of using the facade. `login()` returns the authorization redirect and `callback($request->query())` returns the authenticated local user; the supplied controllers call these methods for the default routes.

Logout form:

```blade
<form method="POST" action="{{ route('alef-id.logout') }}">
    @csrf
    <button type="submit">Sign out</button>
</form>
```

Logout sends revocation tokens only in POST request bodies. Provider logout never places an ID token or access token in the URL. If discovery or revocation is unavailable, local logout still completes and only the exception class is logged.

## Token and session security

- Access, refresh, and ID tokens are stored as SDK `TokenSet` objects in the Laravel session. No browser `localStorage`, `sessionStorage`, or package-managed persistent browser storage is used.
- Use database or Redis sessions in production. Laravel's cookie session driver stores encrypted session data in the browser; applications that must keep tokens entirely off the client must not select it.
- Authorization transactions are session-backed, hashed by state key, expire, and are consumed once.
- Access tokens expiring within 30 seconds are refreshed when a refresh token exists. If a refresh omits a rotated refresh token or ID token, the existing refresh token and previously validated claims are retained.
- UserInfo access tokens are sent only in the `Authorization: Bearer` header. UserInfo `sub` must match the signed ID token.
- Do not log `TokenSet`, request bodies, callback requests, authorization URLs, or session contents. SDK debug output redacts tokens, but application logs should avoid the objects entirely.
- Callback errors use a generic session message. OAuth `error_description`, response bodies, codes, and tokens are not reflected or logged.
- After sign-in, the package redirects only to a same-origin intended URL or the configured home path.

## Local development

The package's root Composer metadata includes a path repository at `../alef-id-php` for a local sibling checkout of the ALEF ID PHP SDK. Composer repositories are root-only and are ignored when this package is installed as a dependency; distributed installations resolve `alefdotaf/alef-id-php:^0.1.1` normally. The archive excludes tests and development configuration.

```bash
composer.bat update
/c/alef/php/php.exe vendor/bin/phpunit
composer.bat validate --strict --no-check-publish
composer.bat audit
```

On other systems, use `composer` and `php` normally.

## Verification and limitations

The test suite uses Orchestra Testbench with local PSR HTTP fixtures and real RSA-signed JWTs. It is not a claim of a live identity-provider test. **Live integration: NOT RUN.** Run the host application's login, callback, refresh, UserInfo, account-linking, and logout flows against a deployed ALEF ID environment before production rollout.

The package intentionally does not create users by email, persist tokens in its database table, or provide an API-token guard. Applications remain responsible for authorization policy, CSRF, secure cookies, HTTPS, session infrastructure, and their user-provisioning rules.
