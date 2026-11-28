<?php

declare(strict_types=1);

namespace Heretic\Idp\Http;

use Heretic\Idp\Config;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ClientIp
{
    public function __construct(private Config $config)
    {
    }

    public function of(ServerRequestInterface $request): ?string
    {
        if ($this->config->trustProxy) {
            $forwarded = $request->getHeaderLine('X-Forwarded-For');
            if ($forwarded !== '') {
                $first = trim(explode(',', $forwarded)[0]);
                if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                    return $first;
                }
            }
        }

        $remote = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($remote) && $remote !== '' ? $remote : null;
    }
}
