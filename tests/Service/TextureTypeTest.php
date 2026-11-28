<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests\Service;

use Heretic\Idp\Service\TextureType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextureTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{TextureType, int, int, bool}>
     */
    public static function dimensions(): iterable
    {
        yield 'skin 64x64' => [TextureType::Skin, 64, 64, true];
        yield 'skin legacy 64x32' => [TextureType::Skin, 64, 32, true];
        yield 'skin HD 128x128' => [TextureType::Skin, 128, 128, true];
        yield 'skin wrong ratio' => [TextureType::Skin, 64, 48, false];
        yield 'skin too large' => [TextureType::Skin, 2048, 2048, false];
        yield 'cape 64x32' => [TextureType::Cape, 64, 32, true];
        yield 'cape legacy 22x17' => [TextureType::Cape, 22, 17, true];
        yield 'cape square' => [TextureType::Cape, 64, 64, false];
    }

    #[DataProvider('dimensions')]
    public function testAcceptsDimensions(TextureType $type, int $w, int $h, bool $expected): void
    {
        self::assertSame($expected, $type->acceptsDimensions($w, $h));
    }
}
