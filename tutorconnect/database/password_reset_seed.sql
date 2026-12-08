-- TutorConnect Password Reset Re-Runnable Seed / Baseline Maintenance
-- Purges expired password_resets rows and ensures baseline session_version = 1.
-- Intentionally does NOT seed active usable reset tokens for security.

USE tutorconnect;

DELETE FROM password_resets WHERE expires_at < UTC_TIMESTAMP();

UPDATE users
   SET session_version = 1
 WHERE session_version IS NULL OR session_version < 1;
