<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Repository\TokenRepository;
use Heretic\Idp\Repository\UserRepository;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use PDO;
use PDOException;
use Throwable;

final readonly class AccountService
{
    public const int PASSWORD_MIN_LENGTH = 8;
    /** bcrypt silently ignores bytes past 72; refuse longer passwords instead. */
    public const int PASSWORD_MAX_BYTES = 72;

    public function __construct(
        private PDO $db,
        private UserRepository $users,
        private ProfileRepository $profiles,
        private TokenRepository $tokens,
        private LoginRateLimiter $rateLimiter,
        private ProfileService $profileService,
    ) {
    }

    /**
     * Creates an account with its first player profile.
     *
     * @return array{userId: string, profileId: string}
     */
    public function register(string $email, string $password, string $playerName): array
    {
        $email = trim($email);
        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw YggdrasilException::illegalArgument('Invalid email address.');
        }
        self::assertPasswordPolicy($password);

        if ($this->users->findByEmail($email) !== null) {
            throw YggdrasilException::conflict('Email already registered.');
        }
        $this->profileService->assertNameAvailable($playerName);

        $this->db->beginTransaction();
        try {
            $userId = $this->users->create($email, password_hash($password, PASSWORD_DEFAULT));
            $profileId = $this->profiles->create($userId, $playerName);
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            // Lost a race against a concurrent registration with the same email/name.
            if ($e->getCode() === '23000') {
                throw YggdrasilException::conflict('Email or player name already taken.');
            }
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return ['userId' => $userId, 'profileId' => $profileId];
    }

    /**
     * Changes the password and revokes every token of the account (all sessions must log in again).
     */
    public function changePassword(string $userId, string $currentPassword, string $newPassword): void
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw YggdrasilException::unauthorized();
        }

        // Shares the failed-login counter so a stolen token can't be used to brute-force the password.
        $this->rateLimiter->assertAllowed($user['email'], null);
        if (!password_verify($currentPassword, $user['password_hash'])) {
            $this->rateLimiter->recordFailure($user['email'], null);
            throw YggdrasilException::invalidCredentials();
        }
        $this->rateLimiter->clearLogin($user['email']);
        self::assertPasswordPolicy($newPassword);

        $this->users->updatePasswordHash($userId, password_hash($newPassword, PASSWORD_DEFAULT));
        $this->tokens->deleteByUser($userId);
    }

    /**
     * @return array{id: string, email: string, emailVerified: bool, createdAt: int, profiles: list<array{id: string, name: string}>}
     */
    public function describe(string $userId): array
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw YggdrasilException::unauthorized();
        }

        return [
            'id' => $user['id'],
            'email' => $user['email'],
            'emailVerified' => $user['email_verified_at'] !== null,
            'createdAt' => $user['created_at'],
            'profiles' => array_map(
                static fn (array $p): array => ['id' => $p['id'], 'name' => $p['name']],
                $this->profiles->findByUser($userId),
            ),
        ];
    }

    public static function assertPasswordPolicy(string $password): void
    {
        if (strlen($password) < self::PASSWORD_MIN_LENGTH) {
            throw YggdrasilException::illegalArgument(
                sprintf('Password must be at least %d characters.', self::PASSWORD_MIN_LENGTH),
            );
        }
        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            throw YggdrasilException::illegalArgument(
                sprintf('Password must be at most %d bytes.', self::PASSWORD_MAX_BYTES),
            );
        }
    }
}
