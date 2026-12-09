<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests\Support;

use Heretic\Idp\Support\Pkce;
use PHPUnit\Framework\TestCase;

final class PkceTest extends TestCase
{
    // The example of RFC 7636, appendix B.
    private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    private const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    public function testChallengeMatchesRfcExample(): void
    {
        self::assertSame(self::CHALLENGE, Pkce::challengeFor(self::VERIFIER));
        self::assertTrue(Pkce::isValidChallenge(self::CHALLENGE));
        self::assertTrue(Pkce::matches(self::VERIFIER, self::CHALLENGE));
    }

    public function testRejectsAnotherVerifier(): void
    {
        self::assertFalse(Pkce::matches(str_repeat('a', 43), self::CHALLENGE));
    }

    public function testRejectsMalformedVerifiers(): void
    {
        self::assertFalse(Pkce::isValidVerifier(str_repeat('a', 42)));
        self::assertFalse(Pkce::isValidVerifier(str_repeat('a', 129)));
        self::assertFalse(Pkce::isValidVerifier(str_repeat('a', 42) . '/'));
    }

    public function testRejectsMalformedChallenges(): void
    {
        self::assertFalse(Pkce::isValidChallenge('short'));
        self::assertFalse(Pkce::isValidChallenge(str_repeat('a', 42) . '='));
    }
}
