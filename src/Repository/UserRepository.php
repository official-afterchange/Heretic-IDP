<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use Heretic\Idp\Support\Uuid;
use PDO;

/**
 * @phpstan-type UserRow array{id: string, email: string, email_verified_at: ?int, password_hash: string, created_at: int}
 */
final readonly class UserRepository
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * @return UserRow|null
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);

        return $stmt->fetch() ?: null;
    }

    /**
     * @return UserRow|null
     */
    public function findByProfileName(string $name): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.* FROM users u JOIN profiles p ON p.user_id = u.id WHERE p.name = ?',
        );
        $stmt->execute([$name]);

        return $stmt->fetch() ?: null;
    }

    /**
     * @return UserRow|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function create(string $email, string $passwordHash): string
    {
        $id = Uuid::v4();
        $this->db
            ->prepare('INSERT INTO users (id, email, password_hash, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$id, $email, $passwordHash, time()]);

        return $id;
    }

    public function markEmailVerified(string $id): void
    {
        $this->db
            ->prepare('UPDATE users SET email_verified_at = ? WHERE id = ? AND email_verified_at IS NULL')
            ->execute([time(), $id]);
    }

    public function updatePasswordHash(string $id, string $passwordHash): void
    {
        $this->db
            ->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([$passwordHash, $id]);
    }
}
