-- TutorConnect Tutor Verification, Trust & Location Migration
-- Import AFTER database/schema.sql (and database/courses.sql if present).
-- Engine: InnoDB | Charset: utf8mb4 | Safe to run once on an existing schema.sql database.

USE tutorconnect;

-- 1. Institutions catalog (schools, colleges, universities, coaching centers)
CREATE TABLE institutions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    type ENUM('school', 'college', 'university', 'coaching', 'other') NOT NULL DEFAULT 'university',
    email_domain VARCHAR(100) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uniq_institutions_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Hierarchical locations (Division -> District -> Area)
CREATE TABLE locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL DEFAULT NULL,
    name VARCHAR(100) NOT NULL,
    level ENUM('division', 'district', 'area') NOT NULL,
    INDEX idx_locations_parent (parent_id),
    UNIQUE KEY uniq_locations_parent_name (parent_id, name),
    CONSTRAINT fk_locations_parent
        FOREIGN KEY (parent_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Extend users with phone & email/phone verification timestamps
-- Note: No UNIQUE index on phone; uniqueness among verified accounts is enforced in application code.
ALTER TABLE users
    ADD COLUMN phone VARCHAR(20) NULL DEFAULT NULL AFTER email,
    ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL AFTER phone,
    ADD COLUMN phone_verified_at DATETIME NULL DEFAULT NULL AFTER email_verified_at;

-- 4. Extend tutor_profiles with tutor type, institution proof, venues, 18+ confirmation, and verification status
ALTER TABLE tutor_profiles
    ADD COLUMN tutor_type ENUM('teacher', 'student') NULL DEFAULT NULL AFTER user_id,
    ADD COLUMN institution_id INT UNSIGNED NULL DEFAULT NULL AFTER tutor_type,
    ADD COLUMN institution_other VARCHAR(150) NULL DEFAULT NULL AFTER institution_id,
    ADD COLUMN institution_email VARCHAR(150) NULL DEFAULT NULL AFTER institution_other,
    ADD COLUMN institution_email_verified_at DATETIME NULL DEFAULT NULL AFTER institution_email,
    ADD COLUMN student_valid_until DATE NULL DEFAULT NULL AFTER institution_email_verified_at,
    ADD COLUMN teaching_venues SET('student_home', 'tutor_place', 'public_place', 'campus') NULL DEFAULT NULL AFTER mode,
    ADD COLUMN is_adult_confirmed TINYINT(1) NOT NULL DEFAULT 0 AFTER teaching_venues,
    ADD COLUMN verification_status ENUM('unverified', 'pending', 'verified', 'rejected', 'expired') NOT NULL DEFAULT 'unverified' AFTER verified,
    ADD COLUMN verification_submitted_at DATETIME NULL DEFAULT NULL AFTER verification_status,
    ADD INDEX idx_tutor_verification_status (verification_status),
    ADD CONSTRAINT fk_tutor_profiles_institution
        FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE SET NULL;

-- Backfill existing verified tutors so demo/existing data remains consistent with verification_status
UPDATE tutor_profiles
SET verification_status = 'verified',
    is_adult_confirmed = 1
WHERE verified = 1;

-- 5. Extend bookings with offline venue type, area location, and private confirmed meeting place
ALTER TABLE bookings
    ADD COLUMN venue_type VARCHAR(20) NULL DEFAULT NULL AFTER meeting_link,
    ADD COLUMN location_id INT UNSIGNED NULL DEFAULT NULL AFTER venue_type,
    ADD COLUMN meeting_place VARCHAR(255) NULL DEFAULT NULL AFTER location_id,
    ADD CONSTRAINT fk_bookings_location
        FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL;

-- 6. Verification documents (stored outside public/ in storage/verification/<userId>/)
CREATE TABLE verification_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    doc_type ENUM('teacher_id', 'student_id', 'selfie', 'certificate') NOT NULL,
    file_path VARCHAR(255) NULL DEFAULT NULL,
    original_name VARCHAR(150) NULL DEFAULT NULL,
    id_hash CHAR(64) NULL DEFAULT NULL,
    id_last4 CHAR(4) NULL DEFAULT NULL,
    consent_at DATETIME NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reject_reason VARCHAR(255) NULL DEFAULT NULL,
    reviewed_by INT UNSIGNED NULL DEFAULT NULL,
    reviewed_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_verif_docs_user_status (user_id, status),
    INDEX idx_verif_docs_id_hash (id_hash),
    CONSTRAINT fk_verif_docs_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_verif_docs_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Single-use hashed email verification tokens (account email & institution email)
CREATE TABLE email_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    purpose VARCHAR(30) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_email_tokens_hash (token_hash),
    INDEX idx_email_tokens_user (user_id, purpose),
    CONSTRAINT fk_email_tokens_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Hashed 6-digit phone verification OTPs (simulated delivery)
CREATE TABLE phone_otps (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    phone VARCHAR(20) NOT NULL,
    code_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone_otps_user_created (user_id, created_at),
    CONSTRAINT fk_phone_otps_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Many-to-many tutor <-> area locations (up to 5 areas per offline/both tutor)
CREATE TABLE tutor_locations (
    tutor_id INT UNSIGNED NOT NULL,
    location_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (tutor_id, location_id),
    INDEX idx_tutor_locations_location (location_id),
    CONSTRAINT fk_tutor_locations_tutor
        FOREIGN KEY (tutor_id) REFERENCES tutor_profiles(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_tutor_locations_location
        FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Admin audit log (records every admin decision and private document view)
CREATE TABLE IF NOT EXISTS audit_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    action VARCHAR(60) NOT NULL,
    target_type VARCHAR(30) NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    details VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_logs_admin (admin_id, created_at),
    INDEX idx_audit_logs_target (target_type, target_id),
    CONSTRAINT fk_audit_logs_admin
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Generic rate limits table (OTP send/confirm, verification email send, etc.)
CREATE TABLE IF NOT EXISTS rate_limits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rate_key VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rate_limits_key_time (rate_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Booking safety / abuse reports submitted by students or tutors
CREATE TABLE IF NOT EXISTS reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_id INT UNSIGNED NOT NULL,
    booking_id INT UNSIGNED NOT NULL,
    target_user_id INT UNSIGNED NOT NULL,
    reason VARCHAR(100) NOT NULL,
    details TEXT NULL,
    status ENUM('open','reviewed','dismissed') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reports_status_created (status, created_at),
    INDEX idx_reports_booking (booking_id),
    CONSTRAINT fk_reports_reporter
        FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_reports_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_reports_target
        FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
