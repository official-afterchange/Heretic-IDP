<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Http\ClientIp;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Service\AuthService;
use Heretic\Idp\Support\Uuid;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class AuthController
{
    public function __construct(
        private AuthService $auth,
        private ClientIp $clientIp,
    ) {
    }

    public function authenticate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);

        return Json::respond($response, $this->auth->authenticate(
            Json::requireString($body, 'username'),
            Json::requireString($body, 'password'),
            Json::optionalString($body, 'clientToken'),
            ($body['requestUser'] ?? false) === true,
            $this->clientIp->of($request),
        ));
    }

    public function refresh(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);

        $selectProfileId = null;
        if (isset($body['selectedProfile'])) {
            $id = is_array($body['selectedProfile']) ? ($body['selectedProfile']['id'] ?? null) : null;
            $selectProfileId = is_string($id) ? Uuid::normalize($id) : null;
            if ($selectProfileId === null) {
                throw YggdrasilException::illegalArgument('Invalid selectedProfile.');
            }
        }

        return Json::respond($response, $this->auth->refresh(
            Json::requireString($body, 'accessToken'),
            Json::optionalString($body, 'clientToken'),
            ($body['requestUser'] ?? false) === true,
            $selectProfileId,
        ));
    }

    public function validate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        $this->auth->validate(
            Json::requireString($body, 'accessToken'),
            Json::optionalString($body, 'clientToken'),
        );

        return Json::noContent($response);
    }

    public function invalidate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        $this->auth->invalidate(Json::requireString($body, 'accessToken'));

        return Json::noContent($response);
    }

    public function signout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        $this->auth->signout(
            Json::requireString($body, 'username'),
            Json::requireString($body, 'password'),
            $this->clientIp->of($request),
        );

        return Json::noContent($response);
    }
}
