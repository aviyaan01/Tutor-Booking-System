-- TutorConnect Saved Tutors & Courses (Favorites) Migration
-- Engine: InnoDB | Charset: utf8mb4 | Idempotent / safe to re-run.

USE tutorconnect;

CREATE TABLE IF NOT EXISTS favorites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('tutor', 'course') NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_favorites_user_type_target (user_id, type, target_id),
    INDEX idx_favorites_user_type_created (user_id, type, created_at),
    CONSTRAINT fk_favorites_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
