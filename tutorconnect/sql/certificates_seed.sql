-- TutorConnect Course Completion Certificates Re-Runnable Seed
-- Automatically issues deterministic certificates for any existing enrollments already at 100% completion.

USE tutorconnect;

INSERT IGNORE INTO certificates (enrollment_id, code, issued_at)
SELECT e.id,
       UPPER(LEFT(SHA2(CONCAT('tc-cert-seed-', e.id), 256), 16)),
       UTC_TIMESTAMP()
FROM enrollments e
WHERE (SELECT COUNT(*) FROM lessons l WHERE l.course_id = e.course_id) > 0
  AND (
      SELECT COUNT(*)
      FROM lesson_progress lp
      INNER JOIN lessons l2 ON l2.id = lp.lesson_id
      WHERE lp.student_id = e.student_id AND l2.course_id = e.course_id
  ) >= (SELECT COUNT(*) FROM lessons l3 WHERE l3.course_id = e.course_id);

