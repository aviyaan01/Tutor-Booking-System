-- TutorConnect Weekly Recurring Availability Migration
-- Import AFTER schema.sql. Idempotent: safe to run multiple times on MySQL 8+ / MariaDB 10.4+.
-- Weekly windows are stored in tutor local schedule time (GMT+6 / Asia/Dhaka).

USE tutorconnect;

CREATE TABLE IF NOT EXISTS tutor_availability (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tutor_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT 'ISO-8601 weekday: 1=Monday .. 7=Sunday',
    start_time TIME NOT NULL COMMENT 'Window start in GMT+6 (Asia/Dhaka)',
    end_time TIME NOT NULL COMMENT 'Window end in GMT+6 (Asia/Dhaka)',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_tutor_avail_day (tutor_id, day_of_week, is_active),
    CONSTRAINT fk_tutor_avail_tutor FOREIGN KEY (tutor_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_tutor_avail_day CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT chk_tutor_avail_range CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
