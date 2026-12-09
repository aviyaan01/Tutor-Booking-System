-- TutorConnect Course Coupons Re-Runnable Seed
-- Safe to run multiple times (INSERT IGNORE on UNIQUE code).

USE tutorconnect;

-- Global 20% discount created by admin (user_id = 1)
INSERT IGNORE INTO coupons (code, type, value, course_id, max_uses, used_count, expires_at, active, created_by)
SELECT 'WELCOME20', 'percent', 20.00, NULL, 100, 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 180 DAY), 1, u.id
FROM users u
WHERE u.role = 'admin'
ORDER BY u.id ASC
LIMIT 1;

-- Global 100% free coupon created by admin for testing 100%-off free enrollment
INSERT IGNORE INTO coupons (code, type, value, course_id, max_uses, used_count, expires_at, active, created_by)
SELECT 'FREE100', 'percent', 100.00, NULL, 50, 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 180 DAY), 1, u.id
FROM users u
WHERE u.role = 'admin'
ORDER BY u.id ASC
LIMIT 1;

-- Course-specific fixed discount for the first published paid course, created by its tutor
INSERT IGNORE INTO coupons (code, type, value, course_id, max_uses, used_count, expires_at, active, created_by)
SELECT 'SAVE250', 'fixed', 250.00, c.id, 50, 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 180 DAY), 1, c.tutor_id
FROM courses c
WHERE c.status = 'published' AND c.price > 0
ORDER BY c.id ASC
LIMIT 1;
