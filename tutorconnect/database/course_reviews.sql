-- TutorConnect Course Reviews Migration
-- Engine: InnoDB | Charset: utf8mb4 | Idempotent / safe to re-run.

USE tutorconnect;

CREATE TABLE IF NOT EXISTS course_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(500) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_course_reviews_course_student (course_id, student_id),
    INDEX idx_course_reviews_course_created (course_id, created_at),
    INDEX idx_course_reviews_course_rating (course_id, rating),
    CONSTRAINT fk_course_reviews_course
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_course_reviews_student
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_course_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add courses.rating_avg DECIMAL(3,2) if missing
SET @has_rating_avg := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'courses'
      AND COLUMN_NAME = 'rating_avg'
);
SET @sql_rating_avg := IF(
    @has_rating_avg = 0,
    'ALTER TABLE courses ADD COLUMN rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00 AFTER price',
    'SELECT 1'
);
PREPARE stmt_ra FROM @sql_rating_avg;
EXECUTE stmt_ra;
DEALLOCATE PREPARE stmt_ra;

-- Add courses.rating_count INT UNSIGNED if missing
SET @has_rating_count := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'courses'
      AND COLUMN_NAME = 'rating_count'
);
SET @sql_rating_count := IF(
    @has_rating_count = 0,
    'ALTER TABLE courses ADD COLUMN rating_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER rating_avg',
    'SELECT 1'
);
PREPARE stmt_rc FROM @sql_rating_count;
EXECUTE stmt_rc;
DEALLOCATE PREPARE stmt_rc;

-- Add rating sort index on courses if missing
SET @has_rating_idx := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'courses'
      AND INDEX_NAME = 'idx_courses_rating'
);
SET @sql_rating_idx := IF(
    @has_rating_idx = 0,
    'ALTER TABLE courses ADD INDEX idx_courses_rating (rating_avg, rating_count)',
    'SELECT 1'
);
PREPARE stmt_ri FROM @sql_rating_idx;
EXECUTE stmt_ri;
DEALLOCATE PREPARE stmt_ri;
