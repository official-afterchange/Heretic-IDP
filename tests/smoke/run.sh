#!/usr/bin/env bash
# End-to-end smoke test against a running server with an empty database.
# Usage: tests/smoke/run.sh http://127.0.0.1:8080
set -euo pipefail

BASE="${1:-http://127.0.0.1:8080}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
FAILURES=0

# request METHOD PATH [curl args...] -> sets $STATUS and $BODY
request() {
  local method="$1" path="$2"
  shift 2
  STATUS="$(curl -s -o "$TMP/body" -w '%{http_code}' -X "$method" "$BASE$path" "$@")"
  BODY="$(cat "$TMP/body")"
}

json() { request "$1" "$2" -H 'Content-Type: application/json' -d "$3" "${@:4}"; }

expect() {
  local label="$1" expected="$2"
  if [[ "$STATUS" == "$expected" ]]; then
    echo "ok   $label ($STATUS)"
  else
    echo "FAIL $label: expected $expected, got $STATUS"
    echo "     $BODY"
    FAILURES=$((FAILURES + 1))
  fi
}

check() {
  local label="$1" filter="$2"
  if jq -e "$filter" <<<"$BODY" > /dev/null; then
    echo "ok   $label"
  else
    echo "FAIL $label: jq '$filter' on $BODY"
    FAILURES=$((FAILURES + 1))
  fi
}

# mail_token RECIPIENT SUBJECT -> prints the 64-hex token of the newest matching mail in Mailpit
mail_token() {
  local query id=""
  query="$(jq -rn --arg q "to:$1 subject:\"$2\"" '$q | @uri')"
  for _ in $(seq 1 20); do
    id="$(curl -s "$MAILPIT_URL/api/v1/search?query=$query" | jq -r '.messages[0].ID // empty')"
    [[ -n "$id" ]] && break
    sleep 0.5
  done
  [[ -z "$id" ]] && return 0
  curl -s "$MAILPIT_URL/api/v1/message/$id" | jq -r '.Text' | grep -oE 'token=[0-9a-f]{64}' | head -1 | cut -d= -f2
}

# --- metadata: / is the home page, it sends authlib-injector to the API root
STATUS="$(curl -s -o "$TMP/body" -D "$TMP/headers" -w '%{http_code}' "$BASE/")"
BODY="$(cat "$TMP/body")"
expect "home page" 200
if grep -qi '^x-authlib-injector-api-location: /api/yggdrasil/' "$TMP/headers" && grep -q '<title>' "$TMP/body"; then
  echo "ok   home page is HTML and points to /api/yggdrasil/"
else
  echo "FAIL home page: no HTML or no API Location header"
  FAILURES=$((FAILURES + 1))
fi

request GET /api/yggdrasil/
expect "metadata" 200
check "metadata has public key" '.signaturePublickey | startswith("-----BEGIN PUBLIC KEY-----")'

json POST /api/yggdrasil/authserver/authenticate '{"username":"nobody","password":"wrong-password"}'
expect "API under /api/yggdrasil" 403

# --- registration
json POST /api/account/register '{"email":"smoke@example.com","password":"smoke-password","playerName":"Smoke"}'
expect "register" 201
check "register returns profile" '.profiles[0].name == "Smoke"'
PROFILE_ID="$(jq -r '.profiles[0].id' <<<"$BODY")"

json POST /api/account/register '{"email":"smoke@example.com","password":"smoke-password","playerName":"Other"}'
expect "register duplicate email" 409

# --- authserver
json POST /authserver/authenticate '{"username":"smoke@example.com","password":"wrong-password"}'
expect "authenticate wrong password" 403

json POST /authserver/authenticate '{"username":"Smoke","password":"smoke-password","clientToken":"smoke-client","requestUser":true}'
expect "authenticate by player name" 200
check "authenticate selects profile" ".selectedProfile.id == \"$PROFILE_ID\""
check "authenticate returns user" '.user.id | length == 32'
TOKEN="$(jq -r '.accessToken' <<<"$BODY")"

json POST /authserver/validate "{\"accessToken\":\"$TOKEN\",\"clientToken\":\"smoke-client\"}"
expect "validate" 204

json POST /authserver/validate "{\"accessToken\":\"$TOKEN\",\"clientToken\":\"other-client\"}"
expect "validate wrong client token" 403

json POST /authserver/refresh "{\"accessToken\":\"$TOKEN\",\"clientToken\":\"smoke-client\"}"
expect "refresh" 200
OLD_TOKEN="$TOKEN"
TOKEN="$(jq -r '.accessToken' <<<"$BODY")"

json POST /authserver/validate "{\"accessToken\":\"$OLD_TOKEN\"}"
expect "old token revoked after refresh" 403

# --- account
request GET /api/account -H "Authorization: Bearer $TOKEN"
expect "account info" 200
check "account email" '.email == "smoke@example.com"'

request GET /api/account
expect "account without token" 401

# --- minecraftservices (1.19+ clients)
request GET /minecraftservices/player/attributes -H "Authorization: Bearer $TOKEN"
expect "player attributes" 200
check "multiplayer enabled" '.privileges.multiplayerServer.enabled == true'

request GET /minecraftservices/minecraft/profile -H "Authorization: Bearer $TOKEN"
expect "services profile" 200
check "services profile id" ".id == \"$PROFILE_ID\""

request POST /minecraftservices/player/certificates
expect "certificates without token" 401

request POST /minecraftservices/player/certificates -H "Authorization: Bearer $TOKEN"
expect "player certificates" 200
cp "$TMP/body" "$TMP/cert.json"
request GET /minecraftservices/publickeys
expect "services public keys" 200
cp "$TMP/body" "$TMP/keys.json"

# Do what a game server does: check publicKeySignatureV2 with the key from /publickeys.
if php -r '
  [$cert, $keys, $profile] = [json_decode(file_get_contents($argv[1]), true), json_decode(file_get_contents($argv[2]), true), $argv[3]];
  $strip = fn ($pem) => base64_decode(preg_replace("/-----[A-Z ]+-----|\s+/", "", $pem));
  $publicDer = $strip($cert["keyPair"]["publicKey"]);
  $expiresMs = (int) round((new DateTimeImmutable($cert["expiresAt"]))->format("U.v") * 1000);
  $payload = hex2bin($profile) . pack("J", $expiresMs) . $publicDer;
  $signer = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($keys["playerCertificateKeys"][0]["publicKey"], 64, "\n") . "-----END PUBLIC KEY-----\n";
  $sigOk = openssl_verify($payload, base64_decode($cert["publicKeySignatureV2"]), $signer, OPENSSL_ALGO_SHA1) === 1;
  $private = openssl_pkey_get_private("-----BEGIN PRIVATE KEY-----\n" . chunk_split(base64_encode($strip($cert["keyPair"]["privateKey"])), 64, "\n") . "-----END PRIVATE KEY-----\n");
  $pairOk = $private !== false && $strip(openssl_pkey_get_details($private)["key"]) === $publicDer;
  exit($sigOk && $pairOk ? 0 : 1);
' "$TMP/cert.json" "$TMP/keys.json" "$PROFILE_ID"; then
  echo "ok   certificate signature V2 verifies and key pair matches"
else
  echo "FAIL certificate signature V2 or key pair"
  FAILURES=$((FAILURES + 1))
fi

# --- email verification (needs Mailpit)
if [[ -n "${MAILPIT_URL:-}" ]]; then
  request GET /api/account -H "Authorization: Bearer $TOKEN"
  check "email not verified yet" '.emailVerified == false'

  VERIFY_TOKEN="$(mail_token smoke@example.com "Vérifiez votre adresse email")"
  if [[ -n "$VERIFY_TOKEN" ]]; then echo "ok   verification mail received"; else echo "FAIL verification mail not received"; FAILURES=$((FAILURES + 1)); fi

  request GET "/account/verify-email?token=$VERIFY_TOKEN"
  expect "verify link" 200

  request GET "/account/verify-email?token=$VERIFY_TOKEN"
  expect "verify link is single use" 400

  request GET /api/account -H "Authorization: Bearer $TOKEN"
  check "email verified" '.emailVerified == true'

  request POST /api/account/email/resend -H "Authorization: Bearer $TOKEN"
  expect "resend when already verified" 400
else
  echo "skip email verification (MAILPIT_URL not set)"
fi

# --- textures
php -r '
  $w = 64; $h = 64;
  $raw = str_repeat("\0" . str_repeat("\xff\x00\x00\xff", $w), $h);
  $chunk = fn ($t, $d) => pack("N", strlen($d)) . $t . $d . pack("N", crc32($t . $d));
  echo "\x89PNG\r\n\x1a\n", $chunk("IHDR", pack("NNCCCCC", $w, $h, 8, 6, 0, 0, 0)),
       $chunk("IDAT", gzcompress($raw)), $chunk("IEND", "");
' > "$TMP/skin.png"
printf 'not a png' > "$TMP/bad.png"

request PUT "/api/user/profile/$PROFILE_ID/skin" -H "Authorization: Bearer $TOKEN" \
  -F "file=@$TMP/skin.png;type=image/png" -F model=slim
expect "upload skin" 204

request PUT "/api/user/profile/$PROFILE_ID/skin" -H "Authorization: Bearer $TOKEN" -F "file=@$TMP/bad.png"
expect "upload invalid skin" 400

request PUT "/api/user/profile/$PROFILE_ID/skin" -F "file=@$TMP/skin.png"
expect "upload without token" 401

request GET "/sessionserver/session/minecraft/profile/$PROFILE_ID?unsigned=false"
expect "profile" 200
check "profile is signed" '.properties[0].signature | length > 0'
TEXTURES="$(jq -r '.properties[0].value' <<<"$BODY" | base64 -d)"
BODY="$TEXTURES"
check "textures has slim skin" '.textures.SKIN.metadata.model == "slim"'
SKIN_PATH="$(jq -r '.textures.SKIN.url' <<<"$TEXTURES" | sed "s#^https\?://[^/]*##")"

request GET "$SKIN_PATH"
expect "skin file served" 200

# --- session server
SERVER_ID="-4fc6ed18ac1b0d3f8e4d7f1e6c2c6f0b8a9e3d21"
json POST /sessionserver/session/minecraft/join \
  "{\"accessToken\":\"$TOKEN\",\"selectedProfile\":\"$PROFILE_ID\",\"serverId\":\"$SERVER_ID\"}"
expect "join" 204

request GET "/sessionserver/session/minecraft/hasJoined?username=Smoke&serverId=$SERVER_ID"
expect "hasJoined" 200
check "hasJoined returns profile" ".id == \"$PROFILE_ID\""

request GET "/sessionserver/session/minecraft/hasJoined?username=Smoke&serverId=unknown"
expect "hasJoined wrong serverId" 204

json POST /api/profiles/minecraft '["Smoke","Nobody"]'
expect "lookup by names" 200
check "lookup finds one" 'length == 1 and .[0].name == "Smoke"'

request GET /api/users/profiles/minecraft/smoke
expect "single lookup, case-insensitive" 200
check "single lookup returns the real name" '.name == "Smoke"'

request GET /minecraftservices/minecraft/profile/lookup/name/Smoke
expect "services lookup by name" 200

request GET /api/users/profiles/minecraft/Nobody
expect "single lookup of an unknown name" 404

# --- password change revokes tokens
json POST /api/account/password '{"currentPassword":"smoke-password","newPassword":"new-smoke-password"}' \
  -H "Authorization: Bearer $TOKEN"
expect "change password" 204

json POST /authserver/validate "{\"accessToken\":\"$TOKEN\"}"
expect "token revoked after password change" 403

json POST /authserver/authenticate '{"username":"smoke@example.com","password":"new-smoke-password"}'
expect "login with new password" 200
TOKEN="$(jq -r '.accessToken' <<<"$BODY")"
AUTH=(-H "Authorization: Bearer $TOKEN")

# --- profiles
json POST /api/account/profiles '{"name":"SmokeAlt"}' "${AUTH[@]}"
expect "create second profile" 201
ALT_ID="$(jq -r '.id' <<<"$BODY")"

json POST /api/account/profiles '{"name":"smoke"}' "${AUTH[@]}"
expect "create profile with taken name (case-insensitive)" 409

json PUT "/api/account/profiles/$ALT_ID/name" '{"name":"SmokeRenamed"}' "${AUTH[@]}"
expect "rename profile" 200
check "rename returns new name" '.name == "SmokeRenamed"'

json PUT "/api/account/profiles/$ALT_ID/name" '{"name":"SmokeAgain"}' "${AUTH[@]}"
expect "rename again within cooldown" 403

json POST /api/account/register '{"email":"thief@example.com","password":"thief-password","playerName":"SmokeAlt"}'
expect "register with a recently freed name" 409

json PUT "/api/account/profiles/$PROFILE_ID/name" '{"name":"SmokeRenamed"}' "${AUTH[@]}"
expect "rename to a name owned by another profile" 409

json POST /api/profiles/minecraft '["SmokeRenamed","SmokeAlt"]'
check "lookup sees the new name only" 'length == 1 and .[0].name == "SmokeRenamed"'

request GET /api/account "${AUTH[@]}"
check "account lists both profiles" '.profiles | length == 2'

json POST /authserver/authenticate '{"username":"smoke@example.com","password":"new-smoke-password"}'
check "no auto-selected profile with two profiles" 'has("selectedProfile") | not'
check "two available profiles" '.availableProfiles | length == 2'
MULTI_TOKEN="$(jq -r '.accessToken' <<<"$BODY")"

json POST /authserver/refresh "{\"accessToken\":\"$MULTI_TOKEN\",\"selectedProfile\":{\"id\":\"$ALT_ID\",\"name\":\"SmokeRenamed\"}}"
expect "refresh selecting a profile" 200
check "refresh binds the profile" ".selectedProfile.id == \"$ALT_ID\""

# --- password reset by email (needs Mailpit)
if [[ -n "${MAILPIT_URL:-}" ]]; then
  json POST /api/account/password/forgot '{"email":"nobody@example.com"}'
  expect "forgot password for unknown email (no enumeration)" 204

  json POST /api/account/password/forgot '{"email":"smoke@example.com"}'
  expect "forgot password" 204

  RESET_TOKEN="$(mail_token smoke@example.com "Réinitialisez votre mot de passe")"
  if [[ -n "$RESET_TOKEN" ]]; then echo "ok   reset mail received"; else echo "FAIL reset mail not received"; FAILURES=$((FAILURES + 1)); fi

  request GET "/account/reset-password?token=$RESET_TOKEN"
  expect "reset page" 200

  json POST /api/account/password/reset "{\"token\":\"$RESET_TOKEN\",\"newPassword\":\"short\"}"
  expect "reset with a too short password" 400

  json POST /api/account/password/reset "{\"token\":\"$RESET_TOKEN\",\"newPassword\":\"reset-smoke-password\"}"
  expect "reset password (token survived the failed attempt)" 204

  json POST /api/account/password/reset "{\"token\":\"$RESET_TOKEN\",\"newPassword\":\"another-password\"}"
  expect "reset token is single use" 403

  json POST /authserver/validate "{\"accessToken\":\"$TOKEN\"}"
  expect "tokens revoked after reset" 403

  json POST /authserver/authenticate '{"username":"smoke@example.com","password":"reset-smoke-password"}'
  expect "login with reset password" 200
else
  echo "skip password reset (MAILPIT_URL not set)"
fi

# --- web account page and its static assets
request GET /account -D "$TMP/headers"
expect "account page" 200
if grep -qi "^content-security-policy:.*script-src 'self'" "$TMP/headers"; then
  echo "ok   account page has a strict CSP"
else
  echo "FAIL account page CSP missing"; FAILURES=$((FAILURES + 1))
fi
request GET /assets/account.js
expect "account.js served" 200
request GET /assets/account.css
expect "account.css served" 200

# --- errors
request GET /does-not-exist
expect "unknown route" 404
check "404 is JSON" '.error == "Not Found"'

if (( FAILURES > 0 )); then
  echo "$FAILURES check(s) failed"
  exit 1
fi
echo "All smoke checks passed"
