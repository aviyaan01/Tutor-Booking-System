-- TutorConnect Session Reminders Migration
-- Adds reminder_24h_sent and reminder_1h_sent columns + lookup index on bookings.
-- Engine: InnoDB | Charset: utf8mb4 | Idempotent / safe to re-run.

USE tutorconnect;

SET @has_rem_24 := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'reminder_24h_sent'
);
SET @sql_rem_24 := IF(
    @has_rem_24 = 0,
    'ALTER TABLE bookings ADD COLUMN reminder_24h_sent DATETIME NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_r24 FROM @sql_rem_24;
EXECUTE stmt_r24;
DEALLOCATE PREPARE stmt_r24;

SET @has_rem_1 := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'reminder_1h_sent'
);
SET @sql_rem_1 := IF(
    @has_rem_1 = 0,
    'ALTER TABLE bookings ADD COLUMN reminder_1h_sent DATETIME NULL DEFAULT NULL AFTER reminder_24h_sent',
    'SELECT 1'
);
PREPARE stmt_r1 FROM @sql_rem_1;
EXECUTE stmt_r1;
DEALLOCATE PREPARE stmt_r1;

SET @has_rem_idx := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND INDEX_NAME = 'idx_bookings_reminders'
);
SET @sql_rem_idx := IF(
    @has_rem_idx = 0,
    'ALTER TABLE bookings ADD INDEX idx_bookings_reminders (status, reminder_24h_sent, reminder_1h_sent)',
    'SELECT 1'
);
PREPARE stmt_ridx FROM @sql_rem_idx;
EXECUTE stmt_ridx;
DEALLOCATE PREPARE stmt_ridx;
