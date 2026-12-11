-- TutorConnect Currency Migration (BDT / Taka)
-- Run AFTER schema.sql and courses.sql (if present). Safe to run on MySQL 8 / MariaDB.
-- Expands all money columns to DECIMAL(10,2) for realistic Bangladeshi Taka amounts.

USE tutorconnect;

ALTER TABLE tutor_profiles
    MODIFY COLUMN hourly_rate DECIMAL(10,2) NOT NULL DEFAULT 500.00;

ALTER TABLE bookings
    MODIFY COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0.00;

-- Course module tables (present when database/courses.sql has been imported)
ALTER TABLE courses
    MODIFY COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0.00;

ALTER TABLE enrollments
    MODIFY COLUMN price_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00;

ALTER TABLE payments
    MODIFY COLUMN amount DECIMAL(10,2) NOT NULL DEFAULT 0.00;
