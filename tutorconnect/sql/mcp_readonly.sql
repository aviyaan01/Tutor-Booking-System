-- Read-Only MCP Views & Dedicated Least-Privilege MySQL User
-- Exposes ONLY public tutor, course, lesson-title, and aggregate count columns.
-- NEVER exposes emails, phones, password hashes, verification docs, payments, messages, or notifications.

CREATE OR REPLACE VIEW mcp_public_tutors AS
SELECT
    u.id AS user_id,
    u.name,
    tp.tutor_type,
    tp.bio,
    tp.mode,
    tp.education,
    tp.experience_years,
    tp.avg_rating,
    tp.review_count,
    (
        SELECT MIN(tpl.price)
        FROM tutor_plans tpl
        WHERE tpl.tutor_id = u.id AND tpl.active = 1
    ) AS min_monthly_price,
    (
        SELECT GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ')
        FROM tutor_subjects ts
        INNER JOIN subjects s ON s.id = ts.subject_id AND s.is_active = 1
        WHERE ts.tutor_id = u.id
    ) AS subjects_list
FROM users u
INNER JOIN tutor_profiles tp ON tp.user_id = u.id
WHERE u.role = 'tutor'
  AND u.status = 'active'
  AND tp.verified = 1
  AND tp.verification_status = 'verified';

CREATE OR REPLACE VIEW mcp_public_tutor_subjects AS
SELECT
    ts.tutor_id,
    s.id AS subject_id,
    s.name AS subject_name
FROM tutor_subjects ts
INNER JOIN subjects s ON s.id = ts.subject_id AND s.is_active = 1
INNER JOIN users u ON u.id = ts.tutor_id AND u.role = 'tutor' AND u.status = 'active'
INNER JOIN tutor_profiles tp ON tp.user_id = u.id AND tp.verified = 1 AND tp.verification_status = 'verified';

CREATE OR REPLACE VIEW mcp_public_tutor_plans AS
SELECT
    tpl.tutor_id,
    tpl.classes_per_month,
    tpl.session_minutes,
    tpl.price
FROM tutor_plans tpl
INNER JOIN users u ON u.id = tpl.tutor_id AND u.role = 'tutor' AND u.status = 'active'
INNER JOIN tutor_profiles tp ON tp.user_id = u.id AND tp.verified = 1 AND tp.verification_status = 'verified'
WHERE tpl.active = 1;

CREATE OR REPLACE VIEW mcp_public_courses AS
SELECT
    c.id,
    c.tutor_id,
    u.name AS tutor_name,
    c.subject_id,
    s.name AS subject_name,
    c.title,
    c.description,
    c.price,
    c.rating_avg,
    c.rating_count,
    c.created_at
FROM courses c
INNER JOIN users u ON u.id = c.tutor_id AND u.status = 'active'
LEFT JOIN subjects s ON s.id = c.subject_id AND s.is_active = 1
WHERE c.status = 'published';

CREATE OR REPLACE VIEW mcp_public_course_lessons AS
SELECT
    l.id,
    l.course_id,
    l.title,
    l.duration_seconds,
    l.position,
    l.is_free_preview
FROM lessons l
INNER JOIN courses c ON c.id = l.course_id AND c.status = 'published';

CREATE OR REPLACE VIEW mcp_public_platform_stats AS
SELECT
    (SELECT COUNT(*) FROM mcp_public_tutors) AS verified_tutors,
    (SELECT COUNT(*) FROM mcp_public_courses) AS published_courses,
    (SELECT COUNT(*) FROM bookings WHERE status = 'completed') AS completed_sessions;

-- Dedicated least-privilege MySQL user (SELECT only on the 6 public views above)
CREATE USER IF NOT EXISTS 'tutorconnect_mcp'@'localhost' IDENTIFIED BY 'McpReadOnly!2026';
CREATE USER IF NOT EXISTS 'tutorconnect_mcp'@'127.0.0.1' IDENTIFIED BY 'McpReadOnly!2026';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'tutorconnect_mcp'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'tutorconnect_mcp'@'127.0.0.1';

GRANT SELECT ON tutorconnect.mcp_public_tutors TO 'tutorconnect_mcp'@'localhost', 'tutorconnect_mcp'@'127.0.0.1';
GRANT SELECT ON tutorconnect.mcp_public_tutor_subjects TO 'tutorconnect_mcp'@'localhost', 'tutorconnect_mcp'@'127.0.0.1';
GRANT SELECT ON tutorconnect.mcp_public_tutor_plans TO 'tutorconnect_mcp'@'localhost', 'tutorconnect_mcp'@'127.0.0.1';
GRANT SELECT ON tutorconnect.mcp_public_courses TO 'tutorconnect_mcp'@'localhost', 'tutorconnect_mcp'@'127.0.0.1';
GRANT SELECT ON tutorconnect.mcp_public_course_lessons TO 'tutorconnect_mcp'@'localhost', 'tutorconnect_mcp'@'127.0.0.1';
GRANT SELECT ON tutorconnect.mcp_public_platform_stats TO 'tutorconnect_mcp'@'localhost', 'tutorconnect_mcp'@'127.0.0.1';

FLUSH PRIVILEGES;
