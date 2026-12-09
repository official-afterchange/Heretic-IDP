<?php

declare(strict_types=1);

namespace Heretic\Idp\Support;

/**
 * PKCE (RFC 7636), S256 method only: challenge = BASE64URL(SHA-256(verifier)), without padding.
 */
final class Pkce
{
    /** A verifier: 43 to 128 characters of [A-Za-z0-9-._~] (RFC 7636 §4.1). */
    public static function isValidVerifier(string $verifier): bool
    {
        return preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier) === 1;
    }

    /** An S256 challenge: the base64url of a SHA-256, so exactly 43 characters. */
    public static function isValidChallenge(string $challenge): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) === 1;
    }

    public static function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public static function matches(string $verifier, string $challenge): bool
    {
        return self::isValidVerifier($verifier) && hash_equals($challenge, self::challengeFor($verifier));
    }
}
