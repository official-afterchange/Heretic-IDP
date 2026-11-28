-- Email verification and password reset.

ALTER TABLE users ADD COLUMN email_verified_at INT UNSIGNED NULL AFTER email;

-- Single-use tokens sent by email. Only the SHA-256 of the token is stored.
CREATE TABLE email_tokens (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id    CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    purpose    ENUM('verify', 'reset') NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    expires_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (token_hash),
    KEY idx_email_tokens_user (user_id, purpose),
    KEY idx_email_tokens_expires (expires_at),
    CONSTRAINT fk_email_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
