-- Heretic IDP schema (MariaDB 10.6+)
-- Ids are Yggdrasil "unsigned" UUIDs (32 hex chars). Timestamps are unix seconds.

CREATE TABLE IF NOT EXISTS users (
    id            CHAR(32)     CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    email         VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profiles (
    id         CHAR(32)    CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id    CHAR(32)    CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    -- case-insensitive collation: "Steve" and "steve" are the same name
    name       VARCHAR(16) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    skin_hash  CHAR(64)    CHARACTER SET ascii COLLATE ascii_bin NULL,
    skin_model ENUM('default', 'slim') NOT NULL DEFAULT 'default',
    cape_hash  CHAR(64)    CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_profiles_name (name),
    KEY idx_profiles_user (user_id),
    CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tokens (
    access_token CHAR(32)     CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    client_token VARCHAR(255) NOT NULL,
    user_id      CHAR(32)     CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    profile_id   CHAR(32)     CHARACTER SET ascii COLLATE ascii_bin NULL,
    issued_at    INT UNSIGNED NOT NULL,
    PRIMARY KEY (access_token),
    KEY idx_tokens_user (user_id, issued_at),
    CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_tokens_profile FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS joins (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    server_id    VARCHAR(64)  CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    profile_id   CHAR(32)     CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ip           VARCHAR(45)  CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at   INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_joins_lookup (server_id, profile_id, created_at),
    KEY idx_joins_created (created_at),
    CONSTRAINT fk_joins_profile FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Failed login attempts, bucketed by hashed login and by client IP.
CREATE TABLE IF NOT EXISTS login_failures (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket     CHAR(64)     CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_login_failures_bucket (bucket, created_at),
    KEY idx_login_failures_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Generic rate-limit hits (registrations per IP, ...). bucket = sha256("<action>:<key>").
CREATE TABLE IF NOT EXISTS rate_limit_hits (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket     CHAR(64)     CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_rate_limit_hits_bucket (bucket, created_at),
    KEY idx_rate_limit_hits_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
