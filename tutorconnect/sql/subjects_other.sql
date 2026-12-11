-- ============================================================================
-- TutorConnect Migration: Custom ("Other") Subjects & Admin Approval Queue
-- Adds status, requested_by (FK -> users.id), and created_at to subjects.
-- Existing rows default to status = 'active'.
-- ============================================================================

SET NAMES utf8mb4;

ALTER TABLE subjects
    ADD COLUMN status ENUM('active', 'pending', 'rejected') NOT NULL DEFAULT 'active' AFTER is_active,
    ADD COLUMN requested_by INT UNSIGNED NULL AFTER status,
    ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER requested_by,
    ADD KEY idx_subjects_status (status),
    ADD KEY idx_subjects_requested_by (requested_by),
    ADD CONSTRAINT fk_subjects_requested_by
        FOREIGN KEY (requested_by) REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE;

-- Ensure all pre-existing subjects are explicitly marked 'active'.
UPDATE subjects SET status = 'active' WHERE status IS NULL OR status = '';
