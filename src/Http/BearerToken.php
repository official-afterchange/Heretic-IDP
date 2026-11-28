<?php

declare(strict_types=1);

namespace Heretic\Idp\Http;

use Psr\Http\Message\ServerRequestInterface;

final class BearerToken
{
    public static function from(ServerRequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}
