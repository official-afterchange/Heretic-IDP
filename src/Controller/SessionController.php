<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Http\ClientIp;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Service\SessionService;
use Heretic\Idp\Support\Uuid;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class SessionController
{
    public function __construct(
        private SessionService $sessions,
        private ClientIp $clientIp,
    ) {
    }

    public function join(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        $profileId = Uuid::normalize(Json::requireString($body, 'selectedProfile'));
        if ($profileId === null) {
            throw YggdrasilException::illegalArgument('Invalid selectedProfile.');
        }

        $this->sessions->join(
            Json::requireString($body, 'accessToken'),
            $profileId,
            Json::requireString($body, 'serverId'),
            $this->clientIp->of($request),
        );

        return Json::noContent($response);
    }

    public function hasJoined(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $username = $query['username'] ?? null;
        $serverId = $query['serverId'] ?? null;
        $ip = $query['ip'] ?? null;

        if (!is_string($username) || !is_string($serverId)) {
            return Json::noContent($response);
        }

        $profile = $this->sessions->hasJoined($username, $serverId, is_string($ip) && $ip !== '' ? $ip : null);

        return $profile === null ? Json::noContent($response) : Json::respond($response, $profile);
    }

    /**
     * @param array{uuid: string} $args
     */
    public function profile(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $profileId = Uuid::normalize($args['uuid']);
        if ($profileId === null) {
            return Json::noContent($response);
        }

        // Unsigned unless the caller explicitly passes unsigned=false.
        $signed = ($request->getQueryParams()['unsigned'] ?? 'true') === 'false';
        $profile = $this->sessions->profile($profileId, $signed);

        return $profile === null ? Json::noContent($response) : Json::respond($response, $profile);
    }
}
