-- TutorConnect Course Coupons Migration
-- Idempotent: safe to run multiple times on MySQL / MariaDB.

USE tutorconnect;

CREATE TABLE IF NOT EXISTS coupons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL,
    type ENUM('percent', 'fixed') NOT NULL,
    value DECIMAL(8, 2) NOT NULL,
    course_id INT UNSIGNED NULL DEFAULT NULL,
    max_uses INT UNSIGNED NULL DEFAULT NULL,
    used_count INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NULL DEFAULT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_coupons_code (code),
    KEY idx_coupons_course_active (course_id, active),
    KEY idx_coupons_creator (created_by),
    CONSTRAINT fk_coupons_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE,
    CONSTRAINT fk_coupons_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
