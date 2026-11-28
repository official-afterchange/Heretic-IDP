<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

final readonly class ProfileNameHistoryRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function record(string $profileId, string $oldName): void
    {
        $this->db
            ->prepare('INSERT INTO profile_name_history (profile_id, name, changed_at) VALUES (?, ?, ?)')
            ->execute([$profileId, $oldName, time()]);
    }

    public function lastChangeAt(string $profileId): ?int
    {
        $stmt = $this->db->prepare('SELECT MAX(changed_at) FROM profile_name_history WHERE profile_id = ?');
        $stmt->execute([$profileId]);
        $value = $stmt->fetchColumn();

        return $value === null || $value === false ? null : (int) $value;
    }

    /**
     * Whether $name was given up by another profile after $since (case-insensitive).
     */
    public function isReservedForOther(string $name, int $since, ?string $exceptProfileId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM profile_name_history
             WHERE name = ? AND changed_at >= ? AND profile_id <> ?
             LIMIT 1',
        );
        $stmt->execute([$name, $since, $exceptProfileId ?? '']);

        return $stmt->fetchColumn() !== false;
    }
}
