<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use RuntimeException;

/**
 * Validates uploaded PNG textures and stores them content-addressed as {sha256}.png.
 */
final readonly class TextureStorage
{
    public const int MAX_BYTES = 1024 * 1024;

    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    public function __construct(private Config $config)
    {
    }

    /**
     * @return string sha256 hash of the stored file
     */
    public function store(string $contents, TextureType $type): string
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw YggdrasilException::illegalArgument('Texture file is too large.');
        }

        [$width, $height] = self::pngDimensions($contents);
        if (!$type->acceptsDimensions($width, $height)) {
            throw YggdrasilException::illegalArgument(sprintf(
                'Invalid %s dimensions %dx%d.',
                $type->value,
                $width,
                $height,
            ));
        }

        $hash = hash('sha256', $contents);
        $path = $this->config->texturesPath . '/' . $hash . '.png';

        if (!is_file($path)) {
            if (!is_dir($this->config->texturesPath) && !mkdir($this->config->texturesPath, 0755, true)) {
                throw new RuntimeException('Cannot create textures directory.');
            }
            // Write then rename so a concurrent reader never sees a partial file.
            $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (file_put_contents($tmp, $contents) === false || !rename($tmp, $path)) {
                @unlink($tmp);
                throw new RuntimeException('Cannot write texture file.');
            }
        }

        return $hash;
    }

    /**
     * Reads width/height from the IHDR chunk, which must directly follow the PNG signature.
     *
     * @return array{int, int}
     */
    private static function pngDimensions(string $contents): array
    {
        if (strlen($contents) < 24
            || !str_starts_with($contents, self::PNG_SIGNATURE)
            || substr($contents, 12, 4) !== 'IHDR'
        ) {
            throw YggdrasilException::illegalArgument('Texture must be a PNG image.');
        }

        /** @var array{w: int, h: int} $size */
        $size = unpack('Nw/Nh', substr($contents, 16, 8));

        return [$size['w'], $size['h']];
    }
}
