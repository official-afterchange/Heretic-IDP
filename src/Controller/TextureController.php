<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Stream;

/**
 * Serves skin/cape PNGs stored as {TEXTURES_PATH}/{sha256}.png.
 * In production, prefer letting the web server / CDN serve this directory directly.
 */
final readonly class TextureController
{
    public function __construct(private Config $config)
    {
    }

    /**
     * @param array{hash: string} $args
     */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $hash = $args['hash'];
        $path = $this->config->texturesPath . '/' . $hash . '.png';

        if (preg_match('/^[0-9a-f]{64}$/', $hash) !== 1 || !is_file($path)) {
            throw new HttpNotFoundException($request);
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new HttpNotFoundException($request);
        }

        return $response
            ->withBody(new Stream($handle))
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable');
    }
}
