<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests;

use Heretic\Idp\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testEmptyValuesFallBackToDefaults(): void
    {
        $config = Config::fromEnv([
            'APP_URL' => 'https://idp.example.com/',
            'TEXTURES_BASE_URL' => '',
            'REGISTRATION_ENABLED' => '',
            'MAILER_DSN' => '',
            'DB_PORT' => '',
        ], '/app');

        self::assertSame('https://idp.example.com', $config->appUrl);
        self::assertSame('https://idp.example.com', $config->texturesBaseUrl);
        self::assertTrue($config->registrationEnabled);
        self::assertSame('null://null', $config->mailerDsn);
        self::assertSame(3306, $config->dbPort);
    }

    public function testExplicitValuesWin(): void
    {
        $config = Config::fromEnv([
            'REGISTRATION_ENABLED' => 'false',
            'TEXTURES_PATH' => '/home/container/storage/textures',
            'SIGNING_KEY_PATH' => 'storage/keys/signing.pem',
        ], '/app');

        self::assertFalse($config->registrationEnabled);
        self::assertSame('/home/container/storage/textures', $config->texturesPath);
        self::assertSame('/app/storage/keys/signing.pem', $config->signingKeyPath);
    }
}
