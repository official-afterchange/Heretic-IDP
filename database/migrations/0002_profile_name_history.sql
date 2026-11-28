-- Previous names of each profile: drives the rename cooldown and keeps an old name
-- reserved for its former owner for a while (NAME_RESERVATION_DAYS).

CREATE TABLE profile_name_history (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    profile_id CHAR(32)    CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name       VARCHAR(16) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    changed_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_name_history_profile (profile_id, changed_at),
    KEY idx_name_history_name (name, changed_at),
    CONSTRAINT fk_name_history_profile FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
