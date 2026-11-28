<?php

declare(strict_types=1);

namespace Heretic\Idp\Support;

final class PlayerName
{
    public static function isValid(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_]{3,16}$/', $name) === 1;
    }
}
