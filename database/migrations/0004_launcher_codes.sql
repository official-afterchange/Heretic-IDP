-- Website login for the launcher: the account page hands the launcher a single-use code (through a
-- heretic:// link), which the launcher trades for a session. Only the SHA-256 of the code is stored.
-- code_challenge is the PKCE challenge (RFC 7636, S256): only the launcher that asked for the code holds the
-- matching verifier, so a code caught on the way is useless to anyone else.

CREATE TABLE launcher_codes (
    code_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id        CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    code_challenge CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at     INT UNSIGNED NOT NULL,
    expires_at     INT UNSIGNED NOT NULL,
    PRIMARY KEY (code_hash),
    KEY idx_launcher_codes_expires (expires_at),
    CONSTRAINT fk_launcher_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
