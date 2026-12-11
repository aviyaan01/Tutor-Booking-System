-- TutorConnect Monthly Plans & Subscriptions Migration
-- Import AFTER existing migrations (schema.sql, courses.sql, verification.sql, etc.).
-- Idempotent: safe to run multiple times on MySQL 8+ / MariaDB 10.4+.

USE tutorconnect;

CREATE TABLE IF NOT EXISTS tutor_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tutor_id INT UNSIGNED NOT NULL,
    classes_per_month TINYINT UNSIGNED NOT NULL,
    session_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    price DECIMAL(8, 2) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tutor_plans_tutor_classes (tutor_id, classes_per_month),
    KEY idx_tutor_plans_active (tutor_id, active),
    CONSTRAINT fk_tutor_plans_tutor FOREIGN KEY (tutor_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_tutor_plans_classes CHECK (classes_per_month IN (12, 15)),
    CONSTRAINT chk_tutor_plans_minutes CHECK (session_minutes IN (30, 45, 60, 90)),
    CONSTRAINT chk_tutor_plans_price CHECK (price >= 500.00 AND price <= 50000.00)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    tutor_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    classes_total TINYINT UNSIGNED NOT NULL,
    classes_completed TINYINT UNSIGNED NOT NULL DEFAULT 0,
    price DECIMAL(8, 2) NOT NULL,
    session_minutes SMALLINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('pending_payment', 'active', 'completed', 'cancelled', 'expired') NOT NULL DEFAULT 'pending_payment',
    reschedules_used TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cancelled_reason VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_subscriptions_student_status (student_id, status),
    KEY idx_subscriptions_tutor_status (tutor_id, status),
    KEY idx_subscriptions_plan (plan_id),
    CONSTRAINT fk_subscriptions_student FOREIGN KEY (student_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_subscriptions_tutor FOREIGN KEY (tutor_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_subscriptions_plan FOREIGN KEY (plan_id) REFERENCES tutor_plans (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscription_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    amount DECIMAL(8, 2) NOT NULL,
    status ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
    reference VARCHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subscription_payments_reference (reference),
    KEY idx_sub_payments_subscription (subscription_id, status),
    KEY idx_sub_payments_student (student_id),
    CONSTRAINT fk_sub_payments_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
    CONSTRAINT fk_sub_payments_student FOREIGN KEY (student_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add nullable subscription_id FK to bookings (NULL = single/trial session; existing bookings stay valid)
SET @has_sub_col := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'subscription_id'
);
SET @sql_add_sub_col := IF(
    @has_sub_col = 0,
    'ALTER TABLE bookings ADD COLUMN subscription_id INT UNSIGNED NULL DEFAULT NULL AFTER slot_id',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_sub_col;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_sub_idx := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND INDEX_NAME = 'idx_bookings_subscription'
);
SET @sql_add_sub_idx := IF(
    @has_sub_idx = 0,
    'ALTER TABLE bookings ADD KEY idx_bookings_subscription (subscription_id)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_sub_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_sub_fk := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND CONSTRAINT_NAME = 'fk_bookings_subscription'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql_add_sub_fk := IF(
    @has_sub_fk = 0,
    'ALTER TABLE bookings ADD CONSTRAINT fk_bookings_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_sub_fk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
