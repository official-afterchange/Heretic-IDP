<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Repository\TokenRepository;
use Heretic\Idp\Repository\UserRepository;
use Heretic\Idp\Support\PlayerName;
use Heretic\Idp\Support\Uuid;
use Heretic\Idp\Yggdrasil\YggdrasilException;

final class AuthService
{
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly Config $config,
        private readonly UserRepository $users,
        private readonly ProfileRepository $profiles,
        private readonly TokenRepository $tokens,
        private readonly ProfileSerializer $serializer,
        private readonly LoginRateLimiter $rateLimiter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function authenticate(
        string $login,
        string $password,
        ?string $clientToken,
        bool $requestUser,
        ?string $ip = null,
    ): array {
        return $this->issueSession($this->verifyCredentials($login, $password, $ip), $clientToken, $requestUser);
    }

    /**
     * The session of an /authenticate, for a user already identified another way (the launcher's website login).
     *
     * @return array<string, mixed>
     */
    public function authenticateUser(string $userId, ?string $clientToken): array
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw YggdrasilException::invalidToken();
        }

        return $this->issueSession($user, $clientToken, false);
    }

    /**
     * Issues a token for the user, bound to their profile when they have exactly one.
     *
     * @param array{id: string, email_verified_at: ?int} $user
     * @return array<string, mixed>
     */
    private function issueSession(array $user, ?string $clientToken, bool $requestUser): array
    {
        if ($this->config->requireEmailVerification && $user['email_verified_at'] === null) {
            throw YggdrasilException::forbidden('Email address not verified. Check your inbox.');
        }
        $clientToken ??= Uuid::v4();

        $profiles = $this->profiles->findByUser($user['id']);
        // Auto-bind when there is exactly one profile, like Mojang did.
        $selected = count($profiles) === 1 ? $profiles[0] : null;

        $accessToken = $this->issueToken($clientToken, $user['id'], $selected['id'] ?? null);

        $response = [
            'accessToken' => $accessToken,
            'clientToken' => $clientToken,
            'availableProfiles' => array_map($this->serializer->brief(...), $profiles),
        ];
        if ($selected !== null) {
            $response['selectedProfile'] = $this->serializer->brief($selected);
        }
        if ($requestUser) {
            $response['user'] = $this->userPayload($user['id']);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function refresh(string $accessToken, ?string $clientToken, bool $requestUser, ?string $selectProfileId): array
    {
        $token = $this->tokens->find($accessToken);
        if ($token === null || ($clientToken !== null && $clientToken !== $token['client_token'])) {
            throw YggdrasilException::invalidToken();
        }
        if (time() > $token['issued_at'] + $this->config->tokenRefreshableSeconds) {
            $this->tokens->delete($accessToken);
            throw YggdrasilException::invalidToken();
        }

        $profileId = $token['profile_id'];
        if ($selectProfileId !== null) {
            if ($profileId !== null) {
                throw YggdrasilException::illegalArgument('Access token already has a profile assigned.');
            }
            $profile = $this->profiles->findById($selectProfileId);
            if ($profile === null || $profile['user_id'] !== $token['user_id']) {
                throw YggdrasilException::forbidden('Invalid profile.');
            }
            $profileId = $profile['id'];
        }

        $this->tokens->delete($accessToken);
        $newToken = $this->issueToken($token['client_token'], $token['user_id'], $profileId);

        $response = ['accessToken' => $newToken, 'clientToken' => $token['client_token']];
        if ($profileId !== null) {
            $profile ??= $this->profiles->findById($profileId);
            if ($profile !== null) {
                $response['selectedProfile'] = $this->serializer->brief($profile);
            }
        }
        if ($requestUser) {
            $response['user'] = $this->userPayload($token['user_id']);
        }

        return $response;
    }

    public function validate(string $accessToken, ?string $clientToken): void
    {
        if ($this->findValidToken($accessToken, $clientToken) === null) {
            throw YggdrasilException::invalidToken();
        }
    }

    public function invalidate(string $accessToken): void
    {
        $this->tokens->delete($accessToken);
    }

    public function signout(string $login, string $password, ?string $ip = null): void
    {
        $user = $this->verifyCredentials($login, $password, $ip);
        $this->tokens->deleteByUser($user['id']);
    }

    /**
     * A token usable for gameplay: exists, matches the client, and is within its validity window.
     *
     * @return array{access_token: string, client_token: string, user_id: string, profile_id: ?string, issued_at: int}|null
     */
    public function findValidToken(string $accessToken, ?string $clientToken = null): ?array
    {
        $token = $this->tokens->find($accessToken);
        if ($token === null) {
            return null;
        }
        if ($clientToken !== null && $clientToken !== $token['client_token']) {
            return null;
        }
        if (time() > $token['issued_at'] + $this->config->tokenValidSeconds) {
            return null;
        }

        return $token;
    }

    /**
     * Resolves an "Authorization: Bearer" token for the account APIs, or fails with 401.
     *
     * @return array{access_token: string, client_token: string, user_id: string, profile_id: ?string, issued_at: int}
     */
    public function requireBearer(?string $accessToken): array
    {
        $token = $accessToken === null ? null : $this->findValidToken($accessToken);
        if ($token === null) {
            throw YggdrasilException::unauthorized();
        }

        return $token;
    }

    /**
     * @return array{id: string, email: string, email_verified_at: ?int, password_hash: string, created_at: int}
     */
    private function verifyCredentials(string $login, string $password, ?string $ip): array
    {
        $this->rateLimiter->assertAllowed($login, $ip);

        $user = match (true) {
            str_contains($login, '@') => $this->users->findByEmail($login),
            PlayerName::isValid($login) => $this->users->findByProfileName($login),
            default => null,
        };

        if ($user === null) {
            // Burn comparable time so response timing doesn't reveal whether the account exists.
            password_verify($password, self::$dummyHash ??= password_hash('heretic-dummy', PASSWORD_DEFAULT));
            $this->rateLimiter->recordFailure($login, $ip);
            throw YggdrasilException::invalidCredentials();
        }

        if (!password_verify($password, $user['password_hash'])) {
            $this->rateLimiter->recordFailure($login, $ip);
            throw YggdrasilException::invalidCredentials();
        }

        $this->rateLimiter->clearLogin($login);

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        return $user;
    }

    private function issueToken(string $clientToken, string $userId, ?string $profileId): string
    {
        $accessToken = bin2hex(random_bytes(16));
        $this->tokens->create($accessToken, $clientToken, $userId, $profileId);
        $this->tokens->pruneForUser($userId, $this->config->maxTokensPerUser);

        return $accessToken;
    }

    /**
     * @return array{id: string, properties: list<array{name: string, value: string}>}
     */
    private function userPayload(string $userId): array
    {
        return ['id' => $userId, 'properties' => []];
    }
}
