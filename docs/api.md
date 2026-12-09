# API Reference

All bodies are JSON. UUIDs are unsigned (32 hex chars). Errors use the Yggdrasil format:

```json
{ "error": "ForbiddenOperationException", "errorMessage": "Invalid token." }
```

| Status | `error`                       | When                                  |
|--------|-------------------------------|---------------------------------------|
| 400    | `IllegalArgumentException`    | Missing/invalid field                 |
| 401    | `Unauthorized`                | Missing/invalid bearer token          |
| 403    | `ForbiddenOperationException` | Bad credentials, bad token, bad profile |
| 404    | `Not Found`                   | Unknown route / texture               |
| 409    | `Conflict`                    | Email or player name already taken    |
| 429    | `TooManyRequests`             | Rate limit hit (registration, mails)  |

`/` is the players' home page (HTML). The Yggdrasil API root is **`/api/yggdrasil/`**: every response
carries `X-Authlib-Injector-API-Location: /api/yggdrasil/`, so authlib-injector given the bare domain
follows it there. The Yggdrasil routes below also answer at the root (`/authserver/…`,
`/sessionserver/…`, …) for clients set up before the home page; only the metadata moved.

---

## Metadata

### `GET /api/yggdrasil/`

```json
{
  "meta": {
    "serverName": "Heretic IDP",
    "implementationName": "Heretic IDP",
    "implementationVersion": "0.1.0",
    "feature.non_email_login": true,
    "feature.enable_profile_key": true
  },
  "skinDomains": ["localhost"],
  "signaturePublickey": "-----BEGIN PUBLIC KEY-----\n..."
}
```

## Auth server

### `POST /authserver/authenticate`

Request: `username` (email **or** player name), `password`, optional `clientToken`, `requestUser`.

```json
{
  "accessToken": "…32 hex…",
  "clientToken": "…",
  "availableProfiles": [{ "id": "…", "name": "Steve" }],
  "selectedProfile": { "id": "…", "name": "Steve" },
  "user": { "id": "…", "properties": [] }
}
```

`selectedProfile` is present only when the account has exactly one profile. `user` only with `requestUser: true`.

### `POST /authserver/refresh`

Request: `accessToken`, optional `clientToken`, `requestUser`, `selectedProfile: {id, name}`
(only if the token has no profile yet). Returns a new `accessToken`; the old one is revoked.

### `POST /authserver/validate`

Request: `accessToken`, optional `clientToken`. **204** if valid, **403** otherwise.

### `POST /authserver/invalidate`

Request: `accessToken`. Always **204**.

### `POST /authserver/signout`

Request: `username`, `password`. Revokes all tokens of the account. **204**.

## Session server

### `POST /sessionserver/session/minecraft/join`

Request: `accessToken`, `selectedProfile` (UUID of the token's profile), `serverId`. **204**.

### `GET /sessionserver/session/minecraft/hasJoined?username=&serverId=[&ip=]`

**200** with the signed profile if the player joined within `JOIN_TTL_SECONDS`, otherwise **204**.

### `GET /sessionserver/session/minecraft/profile/{uuid}[?unsigned=false]`

**200** with the profile (signed only with `unsigned=false`), **204** if unknown.

```json
{
  "id": "…",
  "name": "Steve",
  "properties": [
    { "name": "textures", "value": "<base64 JSON>", "signature": "<base64>" }
  ]
}
```

Decoded `value`:

```json
{
  "timestamp": 1764355200000,
  "profileId": "…",
  "profileName": "Steve",
  "textures": {
    "SKIN": { "url": "http://localhost:8080/textures/<sha256>", "metadata": { "model": "slim" } },
    "CAPE": { "url": "http://localhost:8080/textures/<sha256>" }
  }
}
```

## Profiles API

### `POST /api/profiles/minecraft`

Body: `["Steve", "Alex"]` (max 10). Returns `[{ "id": "…", "name": "Steve" }]` for names that exist.

### `GET /api/users/profiles/minecraft/{name}`

Single lookup, case-insensitive (game servers use it for `/whitelist add`, `/op`...). Returns
`{ "id": "…", "name": "Steve" }`, **404** if nobody has that name. Also served at
`GET /minecraftservices/minecraft/profile/lookup/name/{name}`.

### `PUT /api/user/profile/{uuid}/{skin|cape}`

Header `Authorization: Bearer <accessToken>` (token of the profile's owner).
Body `multipart/form-data`:

- `file`: PNG, max 1 MiB. Skins 64x64 / 64x32 (HD multiples up to 1024 wide), capes 64x32 / 22x17.
- `model`: `slim` for Alex-style arms, empty for the classic model (skins only).

**204** on success.

### `DELETE /api/user/profile/{uuid}/{skin|cape}`

Same authorization. Removes the texture from the profile. **204**.

## Minecraft services (1.19+)

authlib-injector redirects `api.minecraftservices.com` to `{api}/minecraftservices`. All but
`/publickeys` need `Authorization: Bearer <accessToken>` **bound to a profile** (403 otherwise).

### `POST /minecraftservices/player/certificates`

Fresh RSA-2048 chat-signing key pair for the token's profile:

```json
{
  "keyPair": {
    "privateKey": "-----BEGIN RSA PRIVATE KEY-----
<PKCS#8 DER, base64>
-----END RSA PRIVATE KEY-----
",
    "publicKey": "-----BEGIN RSA PUBLIC KEY-----
<X.509 DER, base64>
-----END RSA PUBLIC KEY-----
"
  },
  "publicKeySignature": "<base64, 1.19.0>",
  "publicKeySignatureV2": "<base64, 1.19.1+>",
  "expiresAt": "2026-11-30T20:00:00.123Z",
  "refreshedAfter": "2026-11-30T08:00:00.123Z"
}
```

Valid 48 h, refreshed by the client after 36 h. `publicKeySignatureV2` is SHA1withRSA, by the
server signing key, over `profile UUID (16 bytes) || expiresAt millis (int64 BE) || public key DER`.

### `GET /minecraftservices/publickeys`

```json
{ "profilePropertyKeys": [{ "publicKey": "<DER, base64>" }], "playerCertificateKeys": [{ "publicKey": "…" }] }
```

### `GET /minecraftservices/player/attributes`

Privileges (online chat and multiplayer enabled, Realms and telemetry disabled). Without this
endpoint the client greys out multiplayer.

### `GET /minecraftservices/privacy/blocklist`

`{ "blockedProfiles": [] }`

### `GET /minecraftservices/minecraft/profile`

`{ id, name, skins: [{ id, state, url, variant }], capes: [{ id, state, url, alias }] }`

## Account API (Heretic-specific)

Not part of Yggdrasil; meant for the Heretic Launcher and website.

### `POST /api/account/register`

Body: `email`, `password` (8 chars to 72 bytes), `playerName` (3-16 chars, `A-Z a-z 0-9 _`).
**201** with the account (same shape as `GET /api/account`). Limited to `REGISTER_LIMIT_PER_IP`
attempts per `REGISTER_LIMIT_WINDOW_SECONDS` (default 3 per hour). **403** when
`REGISTRATION_ENABLED=false`.

Log in afterwards with `/authserver/authenticate`.

### `GET /api/account`

Header `Authorization: Bearer <accessToken>`.

```json
{
  "id": "…",
  "email": "me@example.com",
  "createdAt": 1764355200,
  "profiles": [{ "id": "…", "name": "Steve" }]
}
```

### `POST /api/account/password`

Header `Authorization: Bearer <accessToken>`. Body: `currentPassword`, `newPassword`.
**204**; every token of the account is revoked, so all sessions (including this one) must log in
again. Wrong `currentPassword` attempts count toward the failed-login limit.

### Web account manager: `GET /account`

Browser page on top of the APIs below: log in, register, forgot password, email verification
status, profiles (skin / cape upload, rename, add), password change. Assets are
`/assets/account.{js,css}`; the page sends `script-src 'self'` with no inline script. The page is in
French and shows `SITE_NAME`; its "Accueil" link goes to the home page `/`.

### Email verification

A verification mail is sent on registration with a link to `GET /account/verify-email?token=…`
(HTML page, valid 24 h, single use). `GET /api/account` exposes `emailVerified`.
With `REQUIRE_EMAIL_VERIFICATION=true`, `/authserver/authenticate` answers 403 until it is verified.

- `POST /api/account/email/resend` (bearer): new link, previous ones stop working. **204**,
  **400** if already verified, **429** past 3 per hour.
- `POST /api/account/email/verify` `{token}`: same as the link, for a launcher-side flow. **204** / **403**.

### Password reset

- `POST /api/account/password/forgot` `{email}`: **always 204**, whether the account exists or not.
  Sends a link to `GET /account/reset-password?token=…` (HTML form, valid 1 h). Limited to 3 per
  email and 5 per IP per hour (**429**).
- `POST /api/account/password/reset` `{token, newPassword}`: **204**, revokes every token of the
  account and marks the email as verified. **400** if the password is invalid (the link stays
  usable), **403** if the link is invalid, expired or already used.

### `POST /api/account/profiles`

Header `Authorization: Bearer <accessToken>`. Body: `name`.
**201** `{ "id": "…", "name": "…" }`. **403** past `MAX_PROFILES_PER_USER`, **409** if the name is
taken or reserved.

### `PUT /api/account/profiles/{uuid}/name`

Header `Authorization: Bearer <accessToken>` (profile owner). Body: `name`.
**200** `{ "id": "…", "name": "…" }`. **403** during the cooldown (the message gives the date of
the next allowed change) or if the profile isn't yours, **409** if the name is taken or reserved.

## Launcher login through the website

The launcher never asks for the password: it sends the player to the website, which hands it back a
single-use code through a `heretic://` link. PKCE (RFC 7636, `S256` only) ties the code to the
launcher that asked for it.

1. The launcher keeps a random `state` and a random `codeVerifier`, then opens
   `/account#/launcher?state=<state>&challenge=<BASE64URL(SHA-256(codeVerifier))>` in the browser.
2. The player logs in if needed and approves. The page calls `POST /api/launcher/authorize`, then
   opens `heretic://auth?code=<code>&state=<state>` (or `heretic://auth?error=access_denied&state=<state>`
   if the player cancels).
3. The launcher checks `state` against its own and calls `POST /api/launcher/token`.

### `POST /api/launcher/authorize`

Header `Authorization: Bearer <accessToken>` (the website session). Body: `codeChallenge` (43 characters).
**200** `{ "code": "…", "expiresIn": 120 }`. **400** if the challenge is malformed.

### `POST /api/launcher/token`

Body: `code`, `codeVerifier`, optional `clientToken`. **200** with the body of
`POST /authserver/authenticate` (the token is bound to the profile when the account has exactly one).
**403** if the code is unknown, expired, already used or the verifier doesn't match: the code is spent
either way. **429** past `RATE_LIMIT_PER_IP` calls per `RATE_LIMIT_WINDOW_SECONDS` from one address.
Expired codes are purged by `bin/cleanup.php`.

## Textures

### `GET /textures/{sha256}`

Serves `storage/textures/{sha256}.png` as `image/png`, **404** otherwise.
