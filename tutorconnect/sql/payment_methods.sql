-- ============================================================================
-- TutorConnect Migration: Simulated Payment Methods (card, bkash, rocket, upay)
-- Adds method + account_hint (last 3 digits only, e.g. "***789") to
-- payments and subscription_payments. Re-runnable safely.
-- ============================================================================

USE tutorconnect;

SET NAMES utf8mb4;

-- 1. payments.method
SET @has_pay_method := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payments'
      AND COLUMN_NAME = 'method'
);
SET @sql_pay_method := IF(
    @has_pay_method = 0,
    "ALTER TABLE payments ADD COLUMN method ENUM('card','bkash','rocket','upay') NOT NULL DEFAULT 'card' AFTER status",
    'SELECT 1'
);
PREPARE stmt_pay_method FROM @sql_pay_method;
EXECUTE stmt_pay_method;
DEALLOCATE PREPARE stmt_pay_method;

-- 2. payments.account_hint
SET @has_pay_hint := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payments'
      AND COLUMN_NAME = 'account_hint'
);
SET @sql_pay_hint := IF(
    @has_pay_hint = 0,
    'ALTER TABLE payments ADD COLUMN account_hint VARCHAR(8) NULL DEFAULT NULL AFTER method',
    'SELECT 1'
);
PREPARE stmt_pay_hint FROM @sql_pay_hint;
EXECUTE stmt_pay_hint;
DEALLOCATE PREPARE stmt_pay_hint;

-- 3. payments index on method
SET @has_pay_idx := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payments'
      AND INDEX_NAME = 'idx_payments_method'
);
SET @sql_pay_idx := IF(
    @has_pay_idx = 0,
    'ALTER TABLE payments ADD INDEX idx_payments_method (method)',
    'SELECT 1'
);
PREPARE stmt_pay_idx FROM @sql_pay_idx;
EXECUTE stmt_pay_idx;
DEALLOCATE PREPARE stmt_pay_idx;

-- 4. subscription_payments.method
SET @has_sub_method := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'subscription_payments'
      AND COLUMN_NAME = 'method'
);
SET @sql_sub_method := IF(
    @has_sub_method = 0,
    "ALTER TABLE subscription_payments ADD COLUMN method ENUM('card','bkash','rocket','upay') NOT NULL DEFAULT 'card' AFTER status",
    'SELECT 1'
);
PREPARE stmt_sub_method FROM @sql_sub_method;
EXECUTE stmt_sub_method;
DEALLOCATE PREPARE stmt_sub_method;

-- 5. subscription_payments.account_hint
SET @has_sub_hint := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'subscription_payments'
      AND COLUMN_NAME = 'account_hint'
);
SET @sql_sub_hint := IF(
    @has_sub_hint = 0,
    'ALTER TABLE subscription_payments ADD COLUMN account_hint VARCHAR(8) NULL DEFAULT NULL AFTER method',
    'SELECT 1'
);
PREPARE stmt_sub_hint FROM @sql_sub_hint;
EXECUTE stmt_sub_hint;
DEALLOCATE PREPARE stmt_sub_hint;

-- 6. subscription_payments index on method
SET @has_sub_idx := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'subscription_payments'
      AND INDEX_NAME = 'idx_sub_payments_method'
);
SET @sql_sub_idx := IF(
    @has_sub_idx = 0,
    'ALTER TABLE subscription_payments ADD INDEX idx_sub_payments_method (method)',
    'SELECT 1'
);
PREPARE stmt_sub_idx FROM @sql_sub_idx;
EXECUTE stmt_sub_idx;
DEALLOCATE PREPARE stmt_sub_idx;
