<?php

declare(strict_types=1);

namespace Heretic\Idp\Support;

/**
 * Yggdrasil uses "unsigned" UUIDs: 32 lowercase hex chars without dashes.
 */
final class Uuid
{
    public static function v4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return bin2hex($bytes);
    }

    public static function isUnsigned(string $value): bool
    {
        return preg_match('/^[0-9a-f]{32}$/', $value) === 1;
    }

    /**
     * Accepts dashed or undashed, any case. Returns null when not a UUID.
     */
    public static function normalize(string $value): ?string
    {
        $value = strtolower(str_replace('-', '', $value));

        return self::isUnsigned($value) ? $value : null;
    }

    public static function toDashed(string $unsigned): string
    {
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($unsigned, 0, 8),
            substr($unsigned, 8, 4),
            substr($unsigned, 12, 4),
            substr($unsigned, 16, 4),
            substr($unsigned, 20, 12),
        );
    }
}
