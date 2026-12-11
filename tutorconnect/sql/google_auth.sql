-- Google OAuth 2.0 / OIDC Foundation Migration
-- Safe to run multiple times (idempotent)

CREATE TABLE IF NOT EXISTS user_identities (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    provider VARCHAR(20) NOT NULL,
    provider_user_id VARCHAR(64) NOT NULL,
    email VARCHAR(190) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login_at DATETIME NULL,
    UNIQUE KEY uniq_provider_identity (provider, provider_user_id),
    INDEX idx_user_identities_user (user_id),
    CONSTRAINT fk_user_identities_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Allow Google-only accounts without a local password
ALTER TABLE users MODIFY COLUMN password_hash VARCHAR(255) NULL;

-- Track account authentication source cleanly (idempotent guard)
SET @has_auth_source := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'auth_source'
);
SET @sql_add_auth_source := IF(
    @has_auth_source = 0,
    "ALTER TABLE users ADD COLUMN auth_source ENUM('password', 'google') NOT NULL DEFAULT 'password' AFTER password_hash",
    'SELECT 1'
);
PREPARE stmt_auth_source FROM @sql_add_auth_source;
EXECUTE stmt_auth_source;
DEALLOCATE PREPARE stmt_auth_source;
