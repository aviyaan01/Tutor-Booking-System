-- TutorConnect Booking-Based Messaging Migration
-- Idempotent: safe to run multiple times on MySQL / MariaDB.

USE tutorconnect;

CREATE TABLE IF NOT EXISTS conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    tutor_id INT UNSIGNED NOT NULL,
    last_message_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_conversations_student_tutor (student_id, tutor_id),
    KEY idx_conversations_student_last (student_id, last_message_at),
    KEY idx_conversations_tutor_last (tutor_id, last_message_at),
    CONSTRAINT fk_conversations_student FOREIGN KEY (student_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_conversations_tutor FOREIGN KEY (tutor_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    body VARCHAR(1000) NOT NULL,
    read_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_messages_conv_id (conversation_id, id),
    KEY idx_messages_unread (conversation_id, sender_id, read_at),
    CONSTRAINT fk_messages_conversation FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE,
    CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Extend reports table cleanly with optional message_id FK for reported chat messages
SET @has_msg_col := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reports'
      AND COLUMN_NAME = 'message_id'
);
SET @sql_add_msg_col := IF(
    @has_msg_col = 0,
    'ALTER TABLE reports ADD COLUMN message_id INT UNSIGNED NULL DEFAULT NULL AFTER booking_id',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_msg_col;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_msg_idx := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reports'
      AND INDEX_NAME = 'idx_reports_message'
);
SET @sql_add_msg_idx := IF(
    @has_msg_idx = 0,
    'ALTER TABLE reports ADD KEY idx_reports_message (message_id)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_msg_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_msg_fk := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reports'
      AND CONSTRAINT_NAME = 'fk_reports_message'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql_add_msg_fk := IF(
    @has_msg_fk = 0,
    'ALTER TABLE reports ADD CONSTRAINT fk_reports_message FOREIGN KEY (message_id) REFERENCES messages (id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_msg_fk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
