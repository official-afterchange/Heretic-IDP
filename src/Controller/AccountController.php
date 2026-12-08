<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\BearerToken;
use Heretic\Idp\Http\ClientIp;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Service\AccountEmailService;
use Heretic\Idp\Service\AccountService;
use Heretic\Idp\Service\AuthService;
use Heretic\Idp\Service\ProfileService;
use Heretic\Idp\Service\RateLimiter;
use Heretic\Idp\Service\WebsiteTokenService;
use Heretic\Idp\Support\Uuid;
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
        private RateLimiter $rateLimiter,
        private ProfileService $profiles,
        private AccountEmailService $emails,
        private WebsiteTokenService $websiteTokens,
        private ProfileRepository $profileRows,
    ) {
    }

    public function register(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!$this->config->registrationEnabled) {
            throw YggdrasilException::forbidden('Registration is disabled.');
        }

        $ip = $this->clientIp->of($request);
        if ($ip !== null) {
            // Every attempt counts, not only successes, so the endpoint can't be used to probe names cheaply.
            $this->rateLimiter->hit(
                'register',
                $ip,
                $this->config->registerLimitPerIp,
                $this->config->registerLimitWindowSeconds,
            );
        }

        $body = Json::body($request);
        $ids = $this->accounts->register(
            Json::requireString($body, 'email'),
            Json::requireString($body, 'password'),
            Json::requireString($body, 'playerName'),
        );
        $this->emails->sendVerification($ids['userId']);

        return Json::respond($response, $this->accounts->describe($ids['userId']), 201);
    }

    public function resendVerification(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        $this->emails->sendVerification($token['user_id']);

        return Json::noContent($response);
    }

    public function verifyEmail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        if (!$this->emails->verify(Json::requireString($body, 'token'))) {
            throw YggdrasilException::forbidden('Invalid or expired verification link.');
        }

        return Json::noContent($response);
    }

    public function forgotPassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        $this->emails->requestPasswordReset(Json::requireString($body, 'email'), $this->clientIp->of($request));

        // Same answer whether or not the account exists.
        return Json::noContent($response);
    }

    public function resetPassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        $this->emails->resetPassword(
            Json::requireString($body, 'token'),
            Json::requireString($body, 'newPassword'),
        );

        return Json::noContent($response);
    }

    public function me(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));

        return Json::respond($response, $this->accounts->describe($token['user_id']));
    }

    /**
     * POST /api/account/website-token: the signed player card the account page hands to the website.
     * 204 when the account has no profile to show.
     */
    public function websiteToken(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        if ($this->config->websiteUrl === '') {
            throw YggdrasilException::forbidden('No website is configured.');
        }

        $profile = WebsiteTokenService::pick($this->profileRows->findByUser($token['user_id']));

        return $profile === null
            ? Json::noContent($response)
            : Json::respond($response, ['token' => $this->websiteTokens->issue($profile)]);
    }

    public function createProfile(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        $body = Json::body($request);

        return Json::respond(
            $response,
            $this->profiles->create($token['user_id'], Json::requireString($body, 'name')),
            201,
        );
    }

    /**
     * @param array{uuid: string} $args
     */
    public function renameProfile(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        $profileId = Uuid::normalize($args['uuid']);
        if ($profileId === null) {
            throw YggdrasilException::illegalArgument('Invalid profile id.');
        }
        $body = Json::body($request);

        return Json::respond(
            $response,
            $this->profiles->rename($token['user_id'], $profileId, Json::requireString($body, 'name')),
        );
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
