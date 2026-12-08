-- TutorConnect Recorded Courses Seed Data
-- Import AFTER database/schema.sql, database/seed.sql, and database/courses.sql.
-- Safe to re-run: truncates ONLY the 5 course tables.
-- NOTE: Lesson video_path entries below point to placeholder filenames.
--       Real MP4 video files must be uploaded via the Tutor Course Editor
--       (stored in storage/videos/<courseId>/<random>.mp4) to stream playback.

USE tutorconnect;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE lesson_progress;
TRUNCATE TABLE payments;
TRUNCATE TABLE enrollments;
TRUNCATE TABLE lessons;
TRUNCATE TABLE courses;
SET FOREIGN_KEY_CHECKS = 1;

-- 4 Published Courses: 2 Free (price = 0.00) + 2 Paid (price > 0.00)
-- Owned by seeded verified tutors:
--   2 = Dr. Maya Rahman, 3 = Alex Carter, 4 = Priya Nair, 6 = Elena Brooks
INSERT INTO courses (id, tutor_id, subject_id, title, description, thumbnail, price, status, reject_reason) VALUES
(1, 2, 1, 'Calculus Foundations: Limits & Derivatives', 'Master core single-variable calculus concepts with step-by-step worked examples covering limits, continuity, and differentiation rules.', NULL, 0.00, 'published', NULL),
(2, 3, 2, 'Intro to PHP 8 & MySQL PDO', 'Build clean, secure server-side web apps using PHP 8 MVC structure, prepared statements, and transaction safety.', NULL, 0.00, 'published', NULL),
(3, 4, 3, 'Classical Mechanics Mastery', 'Intuitive problem-solving lessons on Newton laws, work-energy theorems, momentum, and rotational dynamics for university exams.', NULL, 29.00, 'published', NULL),
(4, 6, 8, 'Applied Biostatistics & Hypothesis Testing', 'Practical walkthroughs of probability distributions, confidence intervals, t-tests, and ANOVA for life sciences students.', NULL, 39.00, 'published', NULL);

-- 12 Sample Lessons (3 per course; lesson 1 is a free preview)
-- Placeholder video_path values require real uploaded MP4 files for streaming.
INSERT INTO lessons (id, course_id, title, description, video_path, duration_seconds, width, height, file_size, position, is_free_preview) VALUES
-- Course 1 (Calculus - Free)
(1,  1, 'Understanding Limits Visually', 'Graphical and algebraic intuition behind two-sided limits and indeterminate forms.', '1/placeholder-calculus-01.mp4', 720, 1920, 1080, 48234496, 1, 1),
(2,  1, 'Continuity and the Squeeze Theorem', 'Formal continuity checks and solving tricky trig limits step by step.', '1/placeholder-calculus-02.mp4', 840, 1920, 1080, 56120320, 2, 0),
(3,  1, 'Derivative Rules & Chain Rule Practice', 'Product, quotient, and chain rule shortcuts with exam-style problems.', '1/placeholder-calculus-03.mp4', 960, 1920, 1080, 64310272, 3, 0),

-- Course 2 (PHP 8 & PDO - Free)
(4,  2, 'Setting Up a Clean PHP 8 MVC Layout', 'Front controller routing, PSR-4 autoloading, and separating views from logic.', '2/placeholder-php-01.mp4', 690, 1920, 1080, 45900800, 1, 1),
(5,  2, 'Prepared Statements & SQL Injection Defense', 'Parameterized queries with PDO, binding types, and safe error handling.', '2/placeholder-php-02.mp4', 810, 1920, 1080, 53400576, 2, 0),
(6,  2, 'Database Transactions in Real Apps', 'Atomic multi-table writes using beginTransaction, commit, and rollBack.', '2/placeholder-php-03.mp4', 900, 1280, 720,  38912000, 3, 0),

-- Course 3 (Classical Mechanics - Paid $29.00)
(7,  3, 'Free-Body Diagrams & Newton Laws', 'A repeatable method for decomposing forces on inclined planes and pulleys.', '3/placeholder-physics-01.mp4', 780, 1920, 1080, 52101120, 1, 1),
(8,  3, 'Work, Kinetic Energy & Conservation', 'Solving conservative and non-conservative force problems cleanly.', '3/placeholder-physics-02.mp4', 930, 1920, 1080, 61800448, 2, 0),
(9,  3, 'Linear Momentum & Elastic Collisions', 'Center-of-mass framing and impulse-momentum exam practice.', '3/placeholder-physics-03.mp4', 870, 1920, 1080, 57900032, 3, 0),

-- Course 4 (Applied Biostatistics - Paid $39.00)
(10, 4, 'Sampling Distributions & Standard Error', 'Why sample means behave predictably and how to interpret confidence intervals.', '4/placeholder-stats-01.mp4', 750, 1920, 1080, 49807360, 1, 1),
(11, 4, 'One-Sample & Two-Sample t-Tests', 'Formulating null hypotheses, computing p-values, and avoiding common pitfalls.', '4/placeholder-stats-02.mp4', 990, 1920, 1080, 66100224, 2, 0),
(12, 4, 'One-Way ANOVA & Post-Hoc Comparisons', 'Comparing three or more experimental groups with clean interpretation.', '4/placeholder-stats-03.mp4', 900, 1920, 1080, 59904000, 3, 0);

-- 2 Enrollments for seeded Student Noyon (user id = 7): 1 Free + 1 Paid
INSERT INTO enrollments (id, student_id, course_id, price_paid) VALUES
(1, 7, 1, 0.00),
(2, 7, 3, 29.00);

-- Simulated Payment record for Noyon's Paid Enrollment (Course 3)
INSERT INTO payments (id, enrollment_id, student_id, course_id, amount, status, reference) VALUES
(1, 2, 7, 3, 29.00, 'paid', 'SIM-SEED-COURSE3-NOYON');

-- Initial Lesson Progress for Noyon (completed lesson 1 of Course 1)
INSERT INTO lesson_progress (student_id, lesson_id) VALUES
(7, 1);
