-- TutorConnect Weekly Recurring Availability Seed (re-runnable / idempotent)
-- Seeds default GMT+6 weekly recurring windows for the 3 seeded tutors (Maya, Alex, Priya).

USE tutorconnect;

-- Tutor 1: Maya Rahman (maya@tutorconnect.local) — Sat, Mon, Wed 17:00-21:00; Fri 10:00-13:00 (GMT+6)
INSERT INTO tutor_availability (tutor_id, day_of_week, start_time, end_time, is_active)
SELECT u.id, v.day_of_week, v.start_time, v.end_time, 1
FROM users u
JOIN (
    SELECT 6 AS day_of_week, '17:00:00' AS start_time, '21:00:00' AS end_time
    UNION ALL SELECT 1, '17:00:00', '21:00:00'
    UNION ALL SELECT 3, '17:00:00', '21:00:00'
    UNION ALL SELECT 5, '10:00:00', '13:00:00'
) v
WHERE u.email = 'maya@tutorconnect.local'
  AND NOT EXISTS (
      SELECT 1 FROM tutor_availability ta
      WHERE ta.tutor_id = u.id
        AND ta.day_of_week = v.day_of_week
        AND ta.start_time = v.start_time
        AND ta.end_time = v.end_time
  );

-- Tutor 2: Alex Chen (alex@tutorconnect.local) — Sun, Tue, Thu 16:00-20:00 (GMT+6)
INSERT INTO tutor_availability (tutor_id, day_of_week, start_time, end_time, is_active)
SELECT u.id, v.day_of_week, v.start_time, v.end_time, 1
FROM users u
JOIN (
    SELECT 7 AS day_of_week, '16:00:00' AS start_time, '20:00:00' AS end_time
    UNION ALL SELECT 2, '16:00:00', '20:00:00'
    UNION ALL SELECT 4, '16:00:00', '20:00:00'
) v
WHERE u.email = 'alex@tutorconnect.local'
  AND NOT EXISTS (
      SELECT 1 FROM tutor_availability ta
      WHERE ta.tutor_id = u.id
        AND ta.day_of_week = v.day_of_week
        AND ta.start_time = v.start_time
        AND ta.end_time = v.end_time
  );

-- Tutor 3: Priya Das (priya@tutorconnect.local) — Sat, Sun, Tue, Thu 18:00-21:00 (GMT+6)
INSERT INTO tutor_availability (tutor_id, day_of_week, start_time, end_time, is_active)
SELECT u.id, v.day_of_week, v.start_time, v.end_time, 1
FROM users u
JOIN (
    SELECT 6 AS day_of_week, '18:00:00' AS start_time, '21:00:00' AS end_time
    UNION ALL SELECT 7, '18:00:00', '21:00:00'
    UNION ALL SELECT 2, '18:00:00', '21:00:00'
    UNION ALL SELECT 4, '18:00:00', '21:00:00'
) v
WHERE u.email = 'priya@tutorconnect.local'
  AND NOT EXISTS (
      SELECT 1 FROM tutor_availability ta
      WHERE ta.tutor_id = u.id
        AND ta.day_of_week = v.day_of_week
        AND ta.start_time = v.start_time
        AND ta.end_time = v.end_time
  );
