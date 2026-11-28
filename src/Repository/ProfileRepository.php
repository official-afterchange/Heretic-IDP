<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use Heretic\Idp\Support\Uuid;
use PDO;

/**
 * @phpstan-type ProfileRow array{
 *     id: string, user_id: string, name: string,
 *     skin_hash: ?string, skin_model: string, cape_hash: ?string, created_at: int
 * }
 */
final readonly class ProfileRepository
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * @return list<ProfileRow>
     */
    public function findByUser(string $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM profiles WHERE user_id = ? ORDER BY created_at');
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * @return ProfileRow|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM profiles WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /**
     * @return ProfileRow|null
     */
    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM profiles WHERE name = ?');
        $stmt->execute([$name]);

        return $stmt->fetch() ?: null;
    }

    /**
     * @param list<string> $names
     * @return list<ProfileRow>
     */
    public function findByNames(array $names): array
    {
        if ($names === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($names), '?'));
        $stmt = $this->db->prepare("SELECT * FROM profiles WHERE name IN ($placeholders)");
        $stmt->execute($names);

        return $stmt->fetchAll();
    }

    /**
     * @param 'default'|'slim' $model
     */
    public function setSkin(string $id, ?string $hash, string $model = 'default'): void
    {
        $this->db
            ->prepare('UPDATE profiles SET skin_hash = ?, skin_model = ? WHERE id = ?')
            ->execute([$hash, $model, $id]);
    }

    public function setCape(string $id, ?string $hash): void
    {
        $this->db
            ->prepare('UPDATE profiles SET cape_hash = ? WHERE id = ?')
            ->execute([$hash, $id]);
    }

    public function rename(string $id, string $name): void
    {
        $this->db->prepare('UPDATE profiles SET name = ? WHERE id = ?')->execute([$name, $id]);
    }

    public function countByUser(string $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM profiles WHERE user_id = ?');
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    public function create(string $userId, string $name): string
    {
        $id = Uuid::v4();
        $this->db
            ->prepare('INSERT INTO profiles (id, user_id, name, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$id, $userId, $name, time()]);

        return $id;
    }
}
