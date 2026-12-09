<?php

declare(strict_types=1);

namespace Heretic\Idp\Repository;

use PDO;

/**
 * Single-use codes of the launcher's website login (see LauncherLoginService). Only their hash is stored.
 */
final readonly class LauncherCodeRepository
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * @return string the raw code (only its hash is stored)
     */
    public function issue(string $userId, string $codeChallenge, int $ttlSeconds): string
    {
        $code = bin2hex(random_bytes(32));
        $now = time();
        $this->db
            ->prepare(
                'INSERT INTO launcher_codes (code_hash, user_id, code_challenge, created_at, expires_at)
                 VALUES (?, ?, ?, ?, ?)',
            )
            ->execute([hash('sha256', $code), $userId, $codeChallenge, $now, $now + $ttlSeconds]);

        return $code;
    }

    /**
     * Deletes the code and returns its user and PKCE challenge if it was still valid. Single use: a wrong
     * verifier burns the code too, so it can't be guessed at.
     *
     * @return array{user_id: string, code_challenge: string}|null
     */
    public function consume(string $code): ?array
    {
        $hash = hash('sha256', $code);
        $stmt = $this->db->prepare(
            'SELECT user_id, code_challenge FROM launcher_codes WHERE code_hash = ? AND expires_at >= ?',
        );
        $stmt->execute([$hash, time()]);
        $row = $stmt->fetch();

        $delete = $this->db->prepare('DELETE FROM launcher_codes WHERE code_hash = ?');
        $delete->execute([$hash]);

        // rowCount guards against two concurrent requests consuming the same code.
        return is_array($row) && $delete->rowCount() === 1
            ? ['user_id' => (string) $row['user_id'], 'code_challenge' => (string) $row['code_challenge']]
            : null;
    }

    public function deleteExpired(): int
    {
        $stmt = $this->db->prepare('DELETE FROM launcher_codes WHERE expires_at < ?');
        $stmt->execute([time()]);

        return $stmt->rowCount();
    }
}
