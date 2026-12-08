<?php

declare(strict_types=1);

namespace Heretic\Idp\Http;

use Heretic\Idp\Config;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * API Location Indication: lets authlib-injector discover the API root from any URL of this server, the home
 * page included. Relative, so it follows the host the client used.
 */
final class AuthlibInjectorHeaderMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('X-Authlib-Injector-API-Location', Config::YGGDRASIL_ROOT . '/');
    }
}
