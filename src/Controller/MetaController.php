<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Service\SignatureService;
use Heretic\Idp\Service\WebsiteTokenService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class MetaController
{
    public function __construct(
        private Config $config,
        private SignatureService $signatures,
        private WebsiteTokenService $websiteTokens,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::respond($response, [
            'meta' => [
                'serverName' => $this->config->serverName,
                'implementationName' => Config::IMPLEMENTATION_NAME,
                'implementationVersion' => Config::VERSION,
                'feature.non_email_login' => true,
                // Player certificates for chat signing (Minecraft 1.19+)
                'feature.enable_profile_key' => true,
            ],
            'skinDomains' => $this->config->skinDomains,
            'signaturePublickey' => $this->signatures->publicKeyPem(),
        ]);
    }

    /**
     * GET /.well-known/jwks.json: the key the website checks its player tokens with. Public, so readable from
     * any origin.
     */
    public function jwks(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::respond($response, $this->websiteTokens->jwks())
            ->withHeader('Access-Control-Allow-Origin', '*')
            ->withHeader('Cache-Control', 'public, max-age=3600');
    }
}
