-- TutorConnect Favorites Re-Runnable Seed
-- Seeds 1 saved tutor (Dr. Maya Rahman, id 2) and 1 saved course (Course 1) for Student Noyon (id 7).

USE tutorconnect;

INSERT IGNORE INTO favorites (user_id, type, target_id)
SELECT 7, 'tutor', 2
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE id = 7)
  AND EXISTS (SELECT 1 FROM tutor_profiles WHERE user_id = 2);

INSERT IGNORE INTO favorites (user_id, type, target_id)
SELECT 7, 'course', 1
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE id = 7)
  AND EXISTS (SELECT 1 FROM courses WHERE id = 1);
