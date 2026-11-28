<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

final readonly class LoginFailureRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function record(string $bucket): void
    {
        $this->db
            ->prepare('INSERT INTO login_failures (bucket, created_at) VALUES (?, ?)')
            ->execute([$bucket, time()]);
    }

    public function countSince(string $bucket, int $since): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM login_failures WHERE bucket = ? AND created_at >= ?');
        $stmt->execute([$bucket, $since]);

        return (int) $stmt->fetchColumn();
    }

    public function clear(string $bucket): void
    {
        $this->db->prepare('DELETE FROM login_failures WHERE bucket = ?')->execute([$bucket]);
    }

    public function deleteOlderThan(int $timestamp): int
    {
        $stmt = $this->db->prepare('DELETE FROM login_failures WHERE created_at < ?');
        $stmt->execute([$timestamp]);

        return $stmt->rowCount();
    }
}
