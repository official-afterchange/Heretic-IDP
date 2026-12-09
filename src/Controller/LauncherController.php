<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\BearerToken;
use Heretic\Idp\Http\ClientIp;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Service\AuthService;
use Heretic\Idp\Service\LauncherLoginService;
use Heretic\Idp\Service\RateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The launcher's website login (see LauncherLoginService).
 */
final readonly class LauncherController
{
    public function __construct(
        private Config $config,
        private AuthService $auth,
        private LauncherLoginService $launcherLogin,
        private ClientIp $clientIp,
        private RateLimiter $rateLimiter,
    ) {
    }

    /** POST /api/launcher/authorize (website session): a code for the player's launcher. */
    public function authorize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        $body = Json::body($request);

        return Json::respond($response, [
            'code' => $this->launcherLogin->authorize($token['user_id'], Json::requireString($body, 'codeChallenge')),
            'expiresIn' => LauncherLoginService::CODE_TTL_SECONDS,
        ]);
    }

    /** POST /api/launcher/token (launcher): the code and its PKCE verifier for a session. */
    public function token(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $ip = $this->clientIp->of($request);
        if ($ip !== null) {
            $this->rateLimiter->hit(
                'launcher-token',
                $ip,
                $this->config->rateLimitPerIp,
                $this->config->rateLimitWindowSeconds,
            );
        }

        $body = Json::body($request);

        return Json::respond($response, $this->launcherLogin->exchange(
            Json::requireString($body, 'code'),
            Json::requireString($body, 'codeVerifier'),
            Json::optionalString($body, 'clientToken'),
        ));
    }
}
