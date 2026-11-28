<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

enum TextureType: string
{
    case Skin = 'skin';
    case Cape = 'cape';

    /**
     * Skins: 64x64 or legacy 64x32, plus HD multiples up to 1024 wide.
     * Capes: 64x32, legacy 22x17, plus HD multiples of 64x32.
     */
    public function acceptsDimensions(int $width, int $height): bool
    {
        return match ($this) {
            self::Skin => $width % 64 === 0 && $width <= 1024
                && ($height === $width || $height * 2 === $width),
            self::Cape => ($width === 22 && $height === 17)
                || ($width % 64 === 0 && $width <= 1024 && $height * 2 === $width),
        };
    }
}
