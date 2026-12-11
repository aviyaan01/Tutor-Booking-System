-- AI Subscription Study Plan Migration
-- Safe to run multiple times (idempotent)

CREATE TABLE IF NOT EXISTS subscription_study_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscription_id INT UNSIGNED NOT NULL,
    goal VARCHAR(300) NOT NULL,
    exam_date DATE NULL,
    subject_name VARCHAR(120) NOT NULL DEFAULT '',
    items_json LONGTEXT NOT NULL,
    status ENUM('ai_draft', 'tutor_approved') NOT NULL DEFAULT 'ai_draft',
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_study_plan_subscription (subscription_id),
    INDEX idx_study_plan_status (status),
    CONSTRAINT fk_study_plan_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
    CONSTRAINT fk_study_plan_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
