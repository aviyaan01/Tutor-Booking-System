-- TutorConnect Password Reset Migration
-- Safe to re-run (idempotent) on MySQL 8 / MariaDB (InnoDB, utf8mb4).

USE tutorconnect;

CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_password_resets_token_hash (token_hash),
    INDEX idx_password_resets_user_used (user_id, used_at),
    INDEX idx_password_resets_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add session_version to users for cross-session invalidation on password reset
SET @has_session_version := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'session_version'
);

SET @add_session_version_sql := IF(
    @has_session_version = 0,
    'ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER dark_mode',
    'SELECT 1'
);

PREPARE stmt_add_sv FROM @add_session_version_sql;
EXECUTE stmt_add_sv;
DEALLOCATE PREPARE stmt_add_sv;
