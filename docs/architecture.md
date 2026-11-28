# Architecture & Auth Flow

Heretic IDP implements the **Yggdrasil** protocol (the legacy Mojang auth/session API) in the shape
expected by [authlib-injector](https://github.com/yushijinhun/authlib-injector). The Heretic Launcher
(or any authlib-injector-enabled client) points to this server instead of Mojang/Microsoft.

## Layout

```
public/index.php        HTTP entry point
config/bootstrap.php    .env loading + DI container (PHP-DI)
config/app.php          Slim app, middleware, error handler
config/routes.php       Route table
src/Controller/         Thin HTTP adapters (parse request -> call service -> JSON)
src/Service/            Protocol logic (AuthService, SessionService, signing, profile JSON)
src/Repository/         PDO access to MariaDB, one class per table
src/Http/               JSON helpers, Yggdrasil error rendering, middleware
src/Yggdrasil/          Protocol error type
database/migrations/    Versioned SQL migrations (applied by bin/migrate.php)
bin/                    CLI tools (keys, user creation, cleanup)
```

## Data model

| Table      | Purpose                                                                 |
|------------|-------------------------------------------------------------------------|
| `users`    | Account: email + password hash (`password_hash`, rehashed on login)     |
| `profiles` | Player identity (UUID, name, skin/cape hashes). A user may own several. |
| `tokens`   | Access tokens, bound to a client token, a user and optionally a profile |
| `joins`    | Short-lived proof that a client joined a server (`serverId`)            |
| `login_failures` | Failed logins, bucketed by SHA-256 of the login and of the client IP |
| `rate_limit_hits` | Other rate-limited actions (registrations per IP)                  |
| `profile_name_history` | Previous names of each profile (rename cooldown, name reservation) |
| `schema_migrations` | Applied migration versions                                     |
| `email_tokens` | Single-use verification / reset links (SHA-256 of the token only)     |

All ids are "unsigned" UUIDs (32 hex chars, no dashes), all timestamps are unix seconds.

## Token lifecycle

```
authenticate ──► token issued (bound to profile if the user has exactly one)
   │
   ├─ age < TOKEN_VALID_SECONDS        → /validate OK, usable for /join
   ├─ age < TOKEN_REFRESHABLE_SECONDS  → /refresh issues a new token, old one is deleted
   └─ older                            → invalid, removed by bin/cleanup.php
```

Each user keeps at most `MAX_TOKENS_PER_USER` tokens; the oldest are dropped. `/signout` revokes
all of a user's tokens; `/invalidate` revokes one.

## Login rate limiting

`/authenticate` and `/signout` count failed logins in a sliding window
(`RATE_LIMIT_WINDOW_SECONDS`, 5 min by default):

- at most `RATE_LIMIT_PER_LOGIN` failures per login (email or player name),
- at most `RATE_LIMIT_PER_IP` failures per client IP.

Past the limit the server answers `403 ForbiddenOperationException` / `Invalid credentials.`
(the message Mojang used), even with a correct password. A successful login clears that login's
counter. Logins and IPs are only stored as SHA-256 hashes.

## Profiles & names

An account owns up to `MAX_PROFILES_PER_USER` profiles (3 by default). Names are unique
case-insensitively (`Steve` and `steve` collide). On rename:

- the old name goes to `profile_name_history`,
- the profile can't be renamed again for `NAME_CHANGE_COOLDOWN_DAYS` (30),
- the old name stays reserved for `NAME_RESERVATION_DAYS` (37): nobody else can take it, the
  former owner can take it back.

The profile UUID never changes, so skins, tokens and server data follow the rename.
With several profiles, `/authenticate` binds none; the launcher picks one via `/refresh`.

## Web account manager

`GET /account` serves an HTML shell; everything else is `public/assets/account.js`, plain JS with
no build step, calling the same JSON APIs as the launcher. The access token is kept in
`sessionStorage` (gone when the tab closes), and the DOM is built with `textContent` only.
The page CSP allows scripts and styles from this origin only, images from this origin and the
texture host. CI drives it in headless Chromium (`tests/browser/account.mjs`) and fails on any
console error, which includes CSP violations.

## Chat signing (1.19+)

`POST /minecraftservices/player/certificates` generates a new RSA-2048 key pair per call (nothing
is stored: the client keeps it until `refreshedAfter`). The public key is signed with the same
server key as textures, published at `/minecraftservices/publickeys`, so game servers running
authlib-injector can verify signed chat messages. `feature.enable_profile_key` in the metadata
tells authlib-injector to use these endpoints instead of disabling chat signing.

## Email

Mails go through Symfony Mailer (`MAILER_DSN`, `null://null` discards them). A send failure is
logged and never fails the request: the user can ask for the mail again. Links point to small
HTML pages served by the IdP (`/account/verify-email`, `/account/reset-password`) sent with
`Referrer-Policy: no-referrer`, `no-store` and a strict CSP, since the token is in the URL.
Only SHA-256 hashes of tokens are stored; tokens are single use and a new one replaces the
previous ones.

## Migrations

`bin/migrate.php` applies `database/migrations/*.sql` in name order and records each version in
`schema_migrations`. Never edit a merged migration: add `NNNN_description.sql` instead.

## Server join flow

```
Client                     Heretic IDP                    Game server
  │  (handshake: server sends serverId) ◄─────────────────────┤
  ├─ POST /sessionserver/.../join ─►│                           │
  │   accessToken, profile, serverId │ store join (+ client IP) │
  │                                  │◄── GET .../hasJoined ────┤
  │                                  │    username, serverId, ip│
  │                                  ├── signed profile ───────►│
```

A join is valid for `JOIN_TTL_SECONDS` (30 s by default). If the game server sends `ip`, it must
match the IP that called `/join` (behind a reverse proxy, enable `TRUST_PROXY`).

## Textures & signatures

Profiles carry a `textures` property: base64 JSON with skin/cape URLs. When signed, it carries a
`SHA1withRSA` signature made with the private key at `SIGNING_KEY_PATH`. Clients verify it with
the public key published at `GET /` (`signaturePublickey`), which authlib-injector injects into
the game. **Rotating the key invalidates every signature cached by clients and servers.**

Texture files are stored as `storage/textures/<sha256>.png` and served at `/textures/<sha256>`.
Their host must appear in `skinDomains` or the vanilla client will refuse to load them.

Uploads (`PUT /api/user/profile/{uuid}/{skin|cape}`) are checked for a PNG signature and valid
dimensions (read from the IHDR header, no GD needed), then stored by content hash: identical
files are stored once. Files no longer referenced by any profile are kept for now.

## Not yet implemented

- Microsoft account linking / migration
