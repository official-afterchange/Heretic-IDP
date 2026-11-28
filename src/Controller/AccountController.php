<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\BearerToken;
use Heretic\Idp\Http\ClientIp;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Repository\RateLimitHitRepository;
use Heretic\Idp\Service\AccountService;
use Heretic\Idp\Service\AuthService;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Heretic account API (not part of Yggdrasil), used by the launcher / website.
 */
final readonly class AccountController
{
    public function __construct(
        private Config $config,
        private AccountService $accounts,
        private AuthService $auth,
        private ClientIp $clientIp,
        private RateLimitHitRepository $hits,
    ) {
    }

    public function register(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!$this->config->registrationEnabled) {
            throw YggdrasilException::forbidden('Registration is disabled.');
        }

        $ip = $this->clientIp->of($request);
        if ($ip !== null) {
            $bucket = hash('sha256', 'register:' . $ip);
            $since = time() - $this->config->registerLimitWindowSeconds;
            if ($this->hits->countSince($bucket, $since) >= $this->config->registerLimitPerIp) {
                throw new YggdrasilException(429, 'TooManyRequests', 'Too many registrations, try again later.');
            }
            // Count every attempt, not only successes, so the endpoint can't be used to probe names cheaply.
            $this->hits->record($bucket);
        }

        $body = Json::body($request);
        $ids = $this->accounts->register(
            Json::requireString($body, 'email'),
            Json::requireString($body, 'password'),
            Json::requireString($body, 'playerName'),
        );

        return Json::respond($response, $this->accounts->describe($ids['userId']), 201);
    }

    public function me(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));

        return Json::respond($response, $this->accounts->describe($token['user_id']));
    }

    public function changePassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        $body = Json::body($request);

        $this->accounts->changePassword(
            $token['user_id'],
            Json::requireString($body, 'currentPassword'),
            Json::requireString($body, 'newPassword'),
        );

        return Json::noContent($response);
    }
}
