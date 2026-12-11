-- TutorConnect Course Reviews Re-Runnable Seed
-- Seeds a review for enrolled student Noyon (user 7, completed lesson 1 of Course 1)
-- and recalculates courses.rating_avg and courses.rating_count.

USE tutorconnect;

INSERT INTO course_reviews (course_id, student_id, rating, comment)
SELECT 1, 7, 5, 'Crystal-clear explanations with step-by-step worked examples. The visual intuition for limits really clicked!'
FROM DUAL
WHERE EXISTS (SELECT 1 FROM courses WHERE id = 1)
  AND EXISTS (SELECT 1 FROM users WHERE id = 7)
ON DUPLICATE KEY UPDATE
    rating = VALUES(rating),
    comment = VALUES(comment);

-- Recompute cached rating_avg and rating_count on all courses
UPDATE courses c
LEFT JOIN (
    SELECT course_id,
           ROUND(AVG(rating), 2) AS avg_r,
           COUNT(*) AS cnt_r
      FROM course_reviews
     GROUP BY course_id
) agg ON agg.course_id = c.id
SET c.rating_avg = COALESCE(agg.avg_r, 0.00),
    c.rating_count = COALESCE(agg.cnt_r, 0);
