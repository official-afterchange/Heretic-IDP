<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\BearerToken;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Service\AuthService;
use Heretic\Idp\Service\PlayerCertificateService;
use Heretic\Idp\Service\SignatureService;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Subset of api.minecraftservices.com that authlib-injector redirects to {api}/minecraftservices.
 * Needed by Minecraft 1.19+ for chat signing and to enable the multiplayer menu.
 */
final readonly class MinecraftServicesController
{
    public function __construct(
        private Config $config,
        private AuthService $auth,
        private ProfileRepository $profiles,
        private SignatureService $signatures,
        private PlayerCertificateService $certificates,
    ) {
    }

    /**
     * POST /player/certificates: chat-signing key pair for the token's profile.
     */
    public function certificates(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::respond($response, $this->certificates->issue($this->profileId($request)));
    }

    /**
     * GET /publickeys: keys game servers use to check profile properties and player certificates.
     */
    public function publicKeys(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $key = ['publicKey' => base64_encode($this->signatures->publicKeyDer())];

        return Json::respond($response, [
            'profilePropertyKeys' => [$key],
            'playerCertificateKeys' => [$key],
        ]);
    }

    /**
     * GET /player/attributes: without it the client greys out multiplayer.
     */
    public function attributes(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->profileId($request);

        return Json::respond($response, [
            'privileges' => [
                'onlineChat' => ['enabled' => true],
                'multiplayerServer' => ['enabled' => true],
                'multiplayerRealms' => ['enabled' => false],
                'telemetry' => ['enabled' => false],
            ],
            'profanityFilterPreferences' => ['profanityFilterOn' => false],
        ]);
    }

    /**
     * GET /privacy/blocklist: no server-side block list yet.
     */
    public function blocklist(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->profileId($request);

        return Json::respond($response, ['blockedProfiles' => []]);
    }

    /**
     * GET /minecraft/profile: the token's profile with its skins and capes.
     */
    public function profile(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $profile = $this->profiles->findById($this->profileId($request));
        if ($profile === null) {
            throw YggdrasilException::unauthorized();
        }

        $skins = [];
        if ($profile['skin_hash'] !== null) {
            $skins[] = [
                'id' => $profile['skin_hash'],
                'state' => 'ACTIVE',
                'url' => $this->textureUrl($profile['skin_hash']),
                'variant' => $profile['skin_model'] === 'slim' ? 'SLIM' : 'CLASSIC',
            ];
        }
        $capes = [];
        if ($profile['cape_hash'] !== null) {
            $capes[] = [
                'id' => $profile['cape_hash'],
                'state' => 'ACTIVE',
                'url' => $this->textureUrl($profile['cape_hash']),
                'alias' => 'Heretic',
            ];
        }

        return Json::respond($response, [
            'id' => $profile['id'],
            'name' => $profile['name'],
            'skins' => $skins,
            'capes' => $capes,
        ]);
    }

    private function profileId(ServerRequestInterface $request): string
    {
        $token = $this->auth->requireBearer(BearerToken::from($request));
        if ($token['profile_id'] === null) {
            throw YggdrasilException::forbidden('The access token is not bound to a profile.');
        }

        return $token['profile_id'];
    }

    private function textureUrl(string $hash): string
    {
        return $this->config->texturesBaseUrl . '/textures/' . $hash;
    }
}
