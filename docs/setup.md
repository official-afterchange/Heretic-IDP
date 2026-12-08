# Development Setup Guide

## Quick start with Docker

No PHP or MariaDB needed, only Docker:

```bash
docker compose up --build        # http://localhost:8080
```

Home page: http://localhost:8080 — account management in the browser: http://localhost:8080/account
Outgoing mails (verification, password reset) are caught by Mailpit: http://localhost:8025

On start the container applies the schema (`bin/migrate.php`) and creates the signing key if
missing. The key, the textures and the database live in named volumes (`keys`, `textures`, `db`),
so they survive restarts and rebuilds. `docker compose down -v` wipes everything, **including the
signing key**.

Create an account:

```bash
curl -X POST http://localhost:8080/api/account/register \
  -H "Content-Type: application/json" \
  -d '{"email":"me@example.com","password":"my-password","playerName":"Steve"}'
```

or from the CLI: `docker compose exec app sh -c 'echo my-password | php bin/create-user.php me@example.com Steve'`.

The rest of this guide covers running without Docker.

## Requirements

- PHP 8.5 with `pdo_mysql`, `openssl`, `json`
- Composer 2
- MariaDB 10.6+

## Install

```bash
git clone https://github.com/official-afterchange/heretic-idp.git
cd heretic-idp
composer install
cp .env.example .env        # then edit DB credentials and URLs
```

## Database

```sql
CREATE DATABASE heretic_idp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'heretic'@'localhost' IDENTIFIED BY 'change-me';
GRANT ALL PRIVILEGES ON heretic_idp.* TO 'heretic'@'localhost';
```

```bash
php bin/migrate.php         # idempotent, safe to re-run after an update
```

## Signing key

```bash
composer keys               # writes storage/keys/signing.pem (RSA 4096)
```

Keep this file secret and backed up. It is git-ignored.

On a Pterodactyl server (Apache PHP egg), `boot.sh` at the repository root runs before Apache on
every start: it applies the migrations, creates this key if it is missing, and purges expired
tokens every hour.

## Create a test account

```bash
echo "my-password" | php bin/create-user.php me@example.com Steve
```

or through the API:

```bash
curl -X POST http://localhost:8080/api/account/register \
  -H "Content-Type: application/json" \
  -d '{"email":"me@example.com","password":"my-password","playerName":"Steve"}'
```

## Run

```bash
composer start              # http://localhost:8080
curl http://localhost:8080/ # API metadata
```

Login test:

```bash
curl -X POST http://localhost:8080/authserver/authenticate \
  -H "Content-Type: application/json" \
  -d '{"username":"me@example.com","password":"my-password","requestUser":true}'
```

## Using it from a client

Start Minecraft with authlib-injector pointing at the server:

```
-javaagent:authlib-injector.jar=http://localhost:8080/api/yggdrasil/
```

The bare domain (`http://localhost:8080`) works too: the home page sends authlib-injector to
`/api/yggdrasil/` with its API Location header.

Game servers need the same agent so that `/hasJoined` goes to Heretic IDP.

## Maintenance

Run `php bin/cleanup.php` periodically (e.g. hourly) to purge expired tokens and joins.

## Tests

```bash
composer test                                   # unit tests
tests/smoke/run.sh http://localhost:8080        # end to end (curl + jq, empty DB)
cd tests/browser && npm i --no-save playwright@1.49.1 && npx playwright install chromium   && node account.mjs http://localhost:8080     # /account in headless Chromium
```
