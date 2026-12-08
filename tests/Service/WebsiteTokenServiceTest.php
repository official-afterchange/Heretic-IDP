<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Service\SignatureService;
use Heretic\Idp\Service\WebsiteTokenService;
use PHPUnit\Framework\TestCase;

final class WebsiteTokenServiceTest extends TestCase
{
    private string $keyPath;
    private WebsiteTokenService $tokens;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        $this->keyPath = (string) tempnam(sys_get_temp_dir(), 'heretic-key');
        file_put_contents($this->keyPath, $pem);

        $config = Config::fromEnv([
            'APP_URL' => 'https://idp.example',
            'WEBSITE_URL' => 'https://heretic.example',
            'SIGNING_KEY_PATH' => $this->keyPath,
        ], '/app');
        $this->tokens = new WebsiteTokenService($config, new SignatureService($config));
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
    }

    public function testTokenVerifiesWithThePublishedKey(): void
    {
        $jwt = $this->tokens->issue(
            ['id' => 'abc', 'name' => 'Kaelith', 'skin_hash' => 'f00d', 'skin_model' => 'slim'],
            1_700_000_000,
        );

        [$header, $claims, $signature] = explode('.', $jwt);
        $decode = static fn (string $part): string => base64_decode(strtr($part, '-_', '+/'), true) ?: '';
        $jwk = $this->tokens->jwks()['keys'][0];

        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $jwk['kid']], json_decode($decode($header), true));
        self::assertSame([
            'iss' => 'https://idp.example',
            'aud' => 'https://heretic.example',
            'sub' => 'abc',
            'name' => 'Kaelith',
            'skin' => 'https://idp.example/textures/f00d',
            'slim' => true,
            'iat' => 1_700_000_000,
            'exp' => 1_700_000_000 + WebsiteTokenService::LIFETIME,
        ], json_decode($decode($claims), true));

        // The JWK (n, e) is the same key: rebuild it and check the signature with it.
        $public = openssl_pkey_get_details(openssl_pkey_get_private((string) file_get_contents($this->keyPath)));
        self::assertNotFalse($public);
        self::assertSame(WebsiteTokenService::b64($public['rsa']['n']), $jwk['n']);
        self::assertSame(WebsiteTokenService::b64($public['rsa']['e']), $jwk['e']);
        self::assertSame(1, openssl_verify("{$header}.{$claims}", $decode($signature), $public['key'], OPENSSL_ALGO_SHA256));
        self::assertStringNotContainsString('=', $jwt);
    }

    public function testPicksTheFirstProfileWithASkin(): void
    {
        $bare = ['id' => 'a', 'skin_hash' => null];
        $dressed = ['id' => 'b', 'skin_hash' => 'f00d'];

        self::assertSame($dressed, WebsiteTokenService::pick([$bare, $dressed]));
        self::assertSame($bare, WebsiteTokenService::pick([$bare]));
        self::assertNull(WebsiteTokenService::pick([]));
    }
}
