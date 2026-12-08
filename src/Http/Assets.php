<?php

declare(strict_types=1);

namespace Heretic\Idp\Http;

/**
 * URLs of public/assets files with a content version (?v=<hash>), so a cache in front of the server
 * (Cloudflare...) can keep them for long and still serves the new file right after a deploy.
 */
final class Assets
{
    /** @var array<string, string> */
    private static array $versions = [];

    public static function url(string $file): string
    {
        $path = dirname(__DIR__, 2) . '/public/assets/' . $file;
        $version = self::$versions[$file] ??= is_file($path) ? substr((string) md5_file($path), 0, 10) : '0';

        return "/assets/{$file}?v={$version}";
    }
}
