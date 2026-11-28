<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

/**
 * Generic hit counter for rate limits other than failed logins (e.g. registrations per IP).
 */
final readonly class RateLimitHitRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function record(string $bucket): void
    {
        $this->db
            ->prepare('INSERT INTO rate_limit_hits (bucket, created_at) VALUES (?, ?)')
            ->execute([$bucket, time()]);
    }

    public function countSince(string $bucket, int $since): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM rate_limit_hits WHERE bucket = ? AND created_at >= ?');
        $stmt->execute([$bucket, $since]);

        return (int) $stmt->fetchColumn();
    }

    public function deleteOlderThan(int $timestamp): int
    {
        $stmt = $this->db->prepare('DELETE FROM rate_limit_hits WHERE created_at < ?');
        $stmt->execute([$timestamp]);

        return $stmt->rowCount();
    }
}
