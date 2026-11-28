<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

/**
 * @phpstan-type TokenRow array{
 *     access_token: string, client_token: string, user_id: string, profile_id: ?string, issued_at: int
 * }
 */
final readonly class TokenRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function create(string $accessToken, string $clientToken, string $userId, ?string $profileId): void
    {
        $this->db
            ->prepare(
                'INSERT INTO tokens (access_token, client_token, user_id, profile_id, issued_at)
                 VALUES (?, ?, ?, ?, ?)',
            )
            ->execute([$accessToken, $clientToken, $userId, $profileId, time()]);
    }

    /**
     * @return TokenRow|null
     */
    public function find(string $accessToken): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM tokens WHERE access_token = ?');
        $stmt->execute([$accessToken]);

        return $stmt->fetch() ?: null;
    }

    public function delete(string $accessToken): void
    {
        $this->db->prepare('DELETE FROM tokens WHERE access_token = ?')->execute([$accessToken]);
    }

    public function deleteByUser(string $userId): void
    {
        $this->db->prepare('DELETE FROM tokens WHERE user_id = ?')->execute([$userId]);
    }

    /**
     * Keeps only the $keep most recent tokens of a user.
     */
    public function pruneForUser(string $userId, int $keep): void
    {
        $stmt = $this->db->prepare(
            'SELECT access_token FROM tokens WHERE user_id = ? ORDER BY issued_at DESC',
        );
        $stmt->execute([$userId]);
        $stale = array_slice($stmt->fetchAll(PDO::FETCH_COLUMN), $keep);

        foreach ($stale as $token) {
            $this->delete($token);
        }
    }

    public function deleteIssuedBefore(int $timestamp): int
    {
        $stmt = $this->db->prepare('DELETE FROM tokens WHERE issued_at < ?');
        $stmt->execute([$timestamp]);

        return $stmt->rowCount();
    }
}
