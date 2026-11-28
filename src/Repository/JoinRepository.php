<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

/**
 * Short-lived records written by /join and consumed by /hasJoined.
 *
 * @phpstan-type JoinRow array{id: int, server_id: string, profile_id: string, ip: ?string, created_at: int}
 */
final readonly class JoinRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function create(string $serverId, string $profileId, ?string $ip): void
    {
        $this->db
            ->prepare('INSERT INTO joins (server_id, profile_id, ip, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$serverId, $profileId, $ip, time()]);
    }

    /**
     * @return JoinRow|null
     */
    public function findRecent(string $serverId, string $profileId, int $ttlSeconds): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM joins
             WHERE server_id = ? AND profile_id = ? AND created_at >= ?
             ORDER BY created_at DESC LIMIT 1',
        );
        $stmt->execute([$serverId, $profileId, time() - $ttlSeconds]);

        return $stmt->fetch() ?: null;
    }

    public function deleteOlderThan(int $ttlSeconds): int
    {
        $stmt = $this->db->prepare('DELETE FROM joins WHERE created_at < ?');
        $stmt->execute([time() - $ttlSeconds]);

        return $stmt->rowCount();
    }
}
