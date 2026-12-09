<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests\Service;

use Heretic\Idp\Service\MailTemplate;
use PHPUnit\Framework\TestCase;

final class MailTemplateTest extends TestCase
{
    private static function render(string $siteName = 'Heretic', string $paragraph = 'Bonjour.'): string
    {
        return MailTemplate::render(
            $siteName,
            'https://example.test',
            'Vérifiez votre adresse email',
            [$paragraph],
            'Vérifier mon adresse',
            'https://example.test/account/verify-email?token=abc&x=1',
            'Si vous n’avez pas créé de compte, ignorez ce message.',
        );
    }

    public function testContainsTheTextsAndTheLink(): void
    {
        $html = self::render();

        self::assertStringContainsString('Vérifiez votre adresse email', $html);
        self::assertStringContainsString('Vérifier mon adresse', $html);
        self::assertStringContainsString('href="https://example.test/account/verify-email?token=abc&amp;x=1"', $html);
        self::assertStringContainsString('href="https://example.test"', $html);
    }

    public function testEscapesEveryText(): void
    {
        $html = self::render('<b>Site</b>', '<script>alert(1)</script>');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>Site</b>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }
}
