-- AI Requests Metadata Log Migration
-- Safe to run multiple times (idempotent)

CREATE TABLE IF NOT EXISTS ai_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    feature VARCHAR(64) NOT NULL,
    status ENUM('ok', 'error', 'blocked', 'fallback') NOT NULL,
    latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
    input_chars INT UNSIGNED NOT NULL DEFAULT 0,
    output_chars INT UNSIGNED NOT NULL DEFAULT 0,
    error_code VARCHAR(64) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ai_requests_created (created_at),
    INDEX idx_ai_requests_user_created (user_id, created_at),
    INDEX idx_ai_requests_feature_status (feature, status),
    CONSTRAINT fk_ai_requests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

