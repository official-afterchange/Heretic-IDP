<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests\Service;

use Heretic\Idp\Service\Pem;
use Heretic\Idp\Service\PlayerCertificateService;
use PHPUnit\Framework\TestCase;

final class PlayerCertificateServiceTest extends TestCase
{
    public function testV2PayloadLayout(): void
    {
        $payload = PlayerCertificateService::v2Payload(
            '069a79f444e94726a5befca90e38aaf5',
            1_700_000_000_123,
            'DER',
        );

        self::assertSame(16 + 8 + 3, strlen($payload));
        self::assertSame('069a79f444e94726a5befca90e38aaf5', bin2hex(substr($payload, 0, 16)));
        self::assertSame('0000018bcfe5687b', bin2hex(substr($payload, 16, 8)));
        self::assertSame('DER', substr($payload, 24));
    }

    public function testV1PayloadUsesJavaMimeBase64(): void
    {
        $payload = PlayerCertificateService::v1Payload(42, str_repeat("\xff", 100));

        self::assertStringStartsWith("42-----BEGIN RSA PUBLIC KEY-----\n", $payload);
        self::assertStringEndsWith("\n-----END RSA PUBLIC KEY-----\n", $payload);
        // 100 bytes -> 136 base64 chars -> one 76-char line, CRLF, then the rest
        self::assertStringContainsString(str_repeat('/', 76) . "\r\n", $payload);
    }

    public function testIsoMillisKeepsMilliseconds(): void
    {
        self::assertSame('2023-11-14T22:13:20.123Z', PlayerCertificateService::isoMillis(1_700_000_000_123));
        self::assertSame('2023-11-14T22:13:20.005Z', PlayerCertificateService::isoMillis(1_700_000_000_005));
    }

    public function testPemRoundTrip(): void
    {
        $der = random_bytes(300);
        $pem = Pem::fromDer($der, 'RSA PUBLIC KEY');

        self::assertStringStartsWith("-----BEGIN RSA PUBLIC KEY-----\n", $pem);
        self::assertSame($der, Pem::toDer($pem));
    }
}
