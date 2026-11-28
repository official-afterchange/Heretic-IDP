<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Service\SignatureService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class MetaController
{
    public function __construct(
        private Config $config,
        private SignatureService $signatures,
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
            ],
            'skinDomains' => $this->config->skinDomains,
            'signaturePublickey' => $this->signatures->publicKeyPem(),
        ]);
    }
}
