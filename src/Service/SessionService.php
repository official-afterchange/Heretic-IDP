<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Repository\JoinRepository;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Support\PlayerName;
use Heretic\Idp\Yggdrasil\YggdrasilException;

final readonly class SessionService
{
    public function __construct(
        private Config $config,
        private AuthService $auth,
        private ProfileRepository $profiles,
        private JoinRepository $joins,
        private ProfileSerializer $serializer,
    ) {
    }

    /**
     * Called by the client before connecting to a server.
     */
    public function join(string $accessToken, string $profileId, string $serverId, ?string $ip): void
    {
        $token = $this->auth->findValidToken($accessToken);
        if ($token === null || $token['profile_id'] !== $profileId) {
            throw YggdrasilException::invalidToken();
        }
        if (!self::isValidServerId($serverId)) {
            throw YggdrasilException::illegalArgument('Invalid serverId.');
        }

        $this->joins->create($serverId, $profileId, $ip);
    }

    /**
     * Called by the game server to verify the client joined. Returns null when not verified.
     *
     * @return array<string, mixed>|null
     */
    public function hasJoined(string $username, string $serverId, ?string $ip): ?array
    {
        if (!PlayerName::isValid($username) || !self::isValidServerId($serverId)) {
            return null;
        }

        $profile = $this->profiles->findByName($username);
        if ($profile === null) {
            return null;
        }

        $join = $this->joins->findRecent($serverId, $profile['id'], $this->config->joinTtlSeconds);
        if ($join === null || ($ip !== null && $join['ip'] !== $ip)) {
            return null;
        }

        return $this->serializer->full($profile, signed: true);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function profile(string $profileId, bool $signed): ?array
    {
        $profile = $this->profiles->findById($profileId);

        return $profile === null ? null : $this->serializer->full($profile, $signed);
    }

    /**
     * Vanilla sends a signed hex SHA-1 digest; accept any short printable ASCII to stay lenient.
     */
    private static function isValidServerId(string $serverId): bool
    {
        return preg_match('/^[\x21-\x7e]{1,64}$/', $serverId) === 1;
    }
}
