<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

final readonly class EmailTokenRepository
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * @param 'verify'|'reset' $purpose
     * @return string the raw token (only its hash is stored)
     */
    public function issue(string $userId, string $purpose, int $ttlSeconds): string
    {
        $token = bin2hex(random_bytes(32));
        $now = time();
        $this->db
            ->prepare(
                'INSERT INTO email_tokens (token_hash, user_id, purpose, created_at, expires_at)
                 VALUES (?, ?, ?, ?, ?)',
            )
            ->execute([hash('sha256', $token), $userId, $purpose, $now, $now + $ttlSeconds]);

        return $token;
    }

    /**
     * Deletes the token and returns its user id if it was valid for $purpose. Single use.
     *
     * @param 'verify'|'reset' $purpose
     */
    public function consume(string $token, string $purpose): ?string
    {
        $hash = hash('sha256', $token);
        $stmt = $this->db->prepare(
            'SELECT user_id FROM email_tokens WHERE token_hash = ? AND purpose = ? AND expires_at >= ?',
        );
        $stmt->execute([$hash, $purpose, time()]);
        $userId = $stmt->fetchColumn();

        $delete = $this->db->prepare('DELETE FROM email_tokens WHERE token_hash = ?');
        $delete->execute([$hash]);

        // rowCount guards against two concurrent requests consuming the same token.
        return is_string($userId) && $delete->rowCount() === 1 ? $userId : null;
    }

    /**
     * @param 'verify'|'reset' $purpose
     */
    public function deleteForUser(string $userId, string $purpose): void
    {
        $this->db
            ->prepare('DELETE FROM email_tokens WHERE user_id = ? AND purpose = ?')
            ->execute([$userId, $purpose]);
    }

    public function deleteExpired(): int
    {
        $stmt = $this->db->prepare('DELETE FROM email_tokens WHERE expires_at < ?');
        $stmt->execute([time()]);

        return $stmt->rowCount();
    }
}
