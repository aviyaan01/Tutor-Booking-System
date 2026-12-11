-- TutorConnect Subscription Management Extension Migration
-- Import AFTER monthly_plans.sql. Idempotent: safe to run multiple times on MySQL 8+ / MariaDB 10.4+.
-- Adds bookings.rescheduled_at (for accurate 'rescheduled' class status) and
-- subscriptions.renewal_notified_at (to prevent duplicate 3-day renewal reminders).

USE tutorconnect;

SET @has_resched_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'rescheduled_at'
);
SET @sql_add_resched := IF(
    @has_resched_col = 0,
    'ALTER TABLE bookings ADD COLUMN rescheduled_at DATETIME NULL DEFAULT NULL AFTER reminder_1h_sent',
    'SELECT 1'
);
PREPARE stmt_resched FROM @sql_add_resched;
EXECUTE stmt_resched;
DEALLOCATE PREPARE stmt_resched;

SET @has_renew_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'subscriptions'
      AND COLUMN_NAME = 'renewal_notified_at'
);
SET @sql_add_renew := IF(
    @has_renew_col = 0,
    'ALTER TABLE subscriptions ADD COLUMN renewal_notified_at DATETIME NULL DEFAULT NULL AFTER cancelled_reason',
    'SELECT 1'
);
PREPARE stmt_renew FROM @sql_add_renew;
EXECUTE stmt_renew;
DEALLOCATE PREPARE stmt_renew;
