-- TutorConnect Seed Data
-- Default password for all seeded accounts: Password123
-- Hash generated via: php database/make_hash.php

USE tutorconnect;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE login_attempts;
TRUNCATE TABLE notifications;
TRUNCATE TABLE reviews;
TRUNCATE TABLE bookings;
TRUNCATE TABLE availability_slots;
TRUNCATE TABLE tutor_subjects;
TRUNCATE TABLE tutor_profiles;
TRUNCATE TABLE subjects;
TRUNCATE TABLE users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1 Admin + 5 Verified Tutors + 3 Students (9 users)
INSERT INTO users (id, name, email, password_hash, role, status, avatar, dark_mode) VALUES
(1, 'Tanvir Ahmed', 'admin@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'admin', 'active', NULL, 0),
(2, 'Dr. Maya Rahman', 'maya@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'tutor', 'active', NULL, 0),
(3, 'Alex Carter', 'alex@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'tutor', 'active', NULL, 0),
(4, 'Priya Nair', 'priya@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'tutor', 'active', NULL, 0),
(5, 'Jordan Lee', 'jordan@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'tutor', 'active', NULL, 0),
(6, 'Elena Brooks', 'elena@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'tutor', 'active', NULL, 0),
(7, 'Noyon', 'noyon@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'student', 'active', NULL, 0),
(8, 'Liam OConnor', 'liam@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'student', 'active', NULL, 0),
(9, 'Noah Patel', 'noah@tutorconnect.local', '$2y$10$308ieeT5TqXqxg3.VMEGD.Ldhn0EmKk5m.Rs8aljmI1YPCUv8kMNy', 'student', 'active', NULL, 0);

-- 8 Active Subjects
INSERT INTO subjects (id, name, is_active) VALUES
(1, 'Mathematics', 1),
(2, 'Computer Science', 1),
(3, 'Physics', 1),
(4, 'Chemistry', 1),
(5, 'English Writing', 1),
(6, 'Economics', 1),
(7, 'Biology', 1),
(8, 'Statistics', 1);

-- 5 Verified Tutor Profiles
INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES
(2, 'PhD in Applied Mathematics helping university students master Calculus, Linear Algebra, and Differential Equations.', 45.00, 'both', 'PhD in Applied Mathematics', 8, 1, 4.76, 2),
(3, 'Senior software engineer focused on Data Structures, Algorithms, PHP/MySQL MVC architecture, and Python.', 35.00, 'online', 'BSc in Computer Science', 5, 1, 4.56, 1),
(4, 'Hands-on Physics and General Chemistry tutor specializing in mechanics, electromagnetism, and exam prep.', 30.00, 'offline', 'MSc in Physics', 4, 1, 4.62, 2),
(5, 'Graduate Economics & Academic Writing mentor guiding essays, research methods, and econometrics.', 28.00, 'both', 'MA in Economics', 3, 1, 0.00, 0),
(6, 'Biostatistics and Life Sciences tutor covering Biology, Genetics, and university Statistics.', 50.00, 'online', 'MSc in Biostatistics', 6, 1, 4.72, 1);


-- Tutor-Subject Links across all 8 subjects
INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES
(2, 1), (2, 3), (2, 8),
(3, 2), (3, 1),
(4, 3), (4, 4),
(5, 5), (5, 6),
(6, 7), (6, 8), (6, 4);

-- 30 Future Open Availability Slots (6 per tutor, using relative dates via DATE_ADD(NOW(), ...))
INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES
-- Tutor 2 (Dr. Maya Rahman) - 6 slots
(1,  2, DATE_ADD(NOW(), INTERVAL 24 HOUR),  DATE_ADD(NOW(), INTERVAL 25 HOUR),  'open'),
(2,  2, DATE_ADD(NOW(), INTERVAL 27 HOUR),  DATE_ADD(NOW(), INTERVAL 28 HOUR),  'open'),
(3,  2, DATE_ADD(NOW(), INTERVAL 48 HOUR),  DATE_ADD(NOW(), INTERVAL 49 HOUR),  'open'),
(4,  2, DATE_ADD(NOW(), INTERVAL 51 HOUR),  DATE_ADD(NOW(), INTERVAL 52 HOUR),  'open'),
(5,  2, DATE_ADD(NOW(), INTERVAL 72 HOUR),  DATE_ADD(NOW(), INTERVAL 73 HOUR),  'open'),
(6,  2, DATE_ADD(NOW(), INTERVAL 96 HOUR),  DATE_ADD(NOW(), INTERVAL 97 HOUR),  'open'),
-- Tutor 3 (Alex Carter) - 6 slots
(7,  3, DATE_ADD(NOW(), INTERVAL 26 HOUR),  DATE_ADD(NOW(), INTERVAL 27 HOUR),  'open'),
(8,  3, DATE_ADD(NOW(), INTERVAL 29 HOUR),  DATE_ADD(NOW(), INTERVAL 30 HOUR),  'open'),
(9,  3, DATE_ADD(NOW(), INTERVAL 50 HOUR),  DATE_ADD(NOW(), INTERVAL 51 HOUR),  'open'),
(10, 3, DATE_ADD(NOW(), INTERVAL 74 HOUR),  DATE_ADD(NOW(), INTERVAL 75 HOUR),  'open'),
(11, 3, DATE_ADD(NOW(), INTERVAL 98 HOUR),  DATE_ADD(NOW(), INTERVAL 99 HOUR),  'open'),
(12, 3, DATE_ADD(NOW(), INTERVAL 120 HOUR), DATE_ADD(NOW(), INTERVAL 121 HOUR), 'open'),
-- Tutor 4 (Priya Nair) - 6 slots
(13, 4, DATE_ADD(NOW(), INTERVAL 28 HOUR),  DATE_ADD(NOW(), INTERVAL 29 HOUR),  'open'),
(14, 4, DATE_ADD(NOW(), INTERVAL 52 HOUR),  DATE_ADD(NOW(), INTERVAL 53 HOUR),  'open'),
(15, 4, DATE_ADD(NOW(), INTERVAL 55 HOUR),  DATE_ADD(NOW(), INTERVAL 56 HOUR),  'open'),
(16, 4, DATE_ADD(NOW(), INTERVAL 76 HOUR),  DATE_ADD(NOW(), INTERVAL 77 HOUR),  'open'),
(17, 4, DATE_ADD(NOW(), INTERVAL 100 HOUR), DATE_ADD(NOW(), INTERVAL 101 HOUR), 'open'),
(18, 4, DATE_ADD(NOW(), INTERVAL 124 HOUR), DATE_ADD(NOW(), INTERVAL 125 HOUR), 'open'),
-- Tutor 5 (Jordan Lee) - 6 slots
(19, 5, DATE_ADD(NOW(), INTERVAL 30 HOUR),  DATE_ADD(NOW(), INTERVAL 31 HOUR),  'open'),
(20, 5, DATE_ADD(NOW(), INTERVAL 54 HOUR),  DATE_ADD(NOW(), INTERVAL 55 HOUR),  'open'),
(21, 5, DATE_ADD(NOW(), INTERVAL 78 HOUR),  DATE_ADD(NOW(), INTERVAL 79 HOUR),  'open'),
(22, 5, DATE_ADD(NOW(), INTERVAL 102 HOUR), DATE_ADD(NOW(), INTERVAL 103 HOUR), 'open'),
(23, 5, DATE_ADD(NOW(), INTERVAL 126 HOUR), DATE_ADD(NOW(), INTERVAL 127 HOUR), 'open'),
(24, 5, DATE_ADD(NOW(), INTERVAL 144 HOUR), DATE_ADD(NOW(), INTERVAL 145 HOUR), 'open'),
-- Tutor 6 (Elena Brooks) - 6 slots
(25, 6, DATE_ADD(NOW(), INTERVAL 32 HOUR),  DATE_ADD(NOW(), INTERVAL 33 HOUR),  'open'),
(26, 6, DATE_ADD(NOW(), INTERVAL 56 HOUR),  DATE_ADD(NOW(), INTERVAL 57 HOUR),  'open'),
(27, 6, DATE_ADD(NOW(), INTERVAL 80 HOUR),  DATE_ADD(NOW(), INTERVAL 81 HOUR),  'open'),
(28, 6, DATE_ADD(NOW(), INTERVAL 104 HOUR), DATE_ADD(NOW(), INTERVAL 105 HOUR), 'open'),
(29, 6, DATE_ADD(NOW(), INTERVAL 128 HOUR), DATE_ADD(NOW(), INTERVAL 129 HOUR), 'open'),
(30, 6, DATE_ADD(NOW(), INTERVAL 150 HOUR), DATE_ADD(NOW(), INTERVAL 151 HOUR), 'open'),
-- Past completed slots matching initial reviews
(31, 2, DATE_ADD(NOW(), INTERVAL -10 DAY), DATE_ADD(DATE_ADD(NOW(), INTERVAL -10 DAY), INTERVAL 1 HOUR), 'booked'),
(32, 2, DATE_ADD(NOW(), INTERVAL -6 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -6 DAY), INTERVAL 1 HOUR),  'booked'),
(33, 3, DATE_ADD(NOW(), INTERVAL -5 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -5 DAY), INTERVAL 1 HOUR),  'booked'),
(34, 4, DATE_ADD(NOW(), INTERVAL -4 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -4 DAY), INTERVAL 1 HOUR),  'booked'),
(35, 4, DATE_ADD(NOW(), INTERVAL -3 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -3 DAY), INTERVAL 1 HOUR),  'booked'),
(36, 6, DATE_ADD(NOW(), INTERVAL -2 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -2 DAY), INTERVAL 1 HOUR),  'booked'),
-- Past completed slots with NO review yet (for testing reviews)
(37, 3, DATE_ADD(NOW(), INTERVAL -1 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -1 DAY), INTERVAL 1 HOUR),  'booked'),
(38, 2, DATE_ADD(NOW(), INTERVAL -1 DAY),  DATE_ADD(DATE_ADD(NOW(), INTERVAL -1 DAY), INTERVAL 1 HOUR),  'booked');

-- Past Completed Bookings matching tutor_profiles ratings
INSERT INTO bookings (id, student_id, tutor_id, slot_id, status, price, meeting_link, active_slot_id) VALUES
(1, 7, 2, 31, 'completed', 45.00, 'https://meet.jit.si/TutorConnect-tc101', NULL),
(2, 8, 2, 32, 'completed', 45.00, NULL, NULL),
(3, 7, 3, 33, 'completed', 35.00, 'https://meet.jit.si/TutorConnect-tc102', NULL),
(4, 8, 4, 34, 'completed', 30.00, NULL, NULL),
(5, 9, 4, 35, 'completed', 30.00, NULL, NULL),
(6, 9, 6, 36, 'completed', 50.00, 'https://meet.jit.si/TutorConnect-tc103', NULL),
(7, 7, 3, 37, 'completed', 35.00, NULL, NULL),
(8, 7, 2, 38, 'completed', 45.00, NULL, NULL);

-- Reviews for completed bookings
INSERT INTO reviews (booking_id, student_id, tutor_id, rating, comment) VALUES
(1, 7, 2, 5, 'Very clear explanations of linear algebra and eigenvalues.'),
(2, 8, 2, 5, 'Structured multivariable calculus review with helpful examples.'),
(3, 7, 3, 4, 'Practical debugging walkthrough on MVC and PDO transactions.'),
(4, 8, 4, 5, 'Great offline mechanics session, very easy to follow.'),
(5, 9, 4, 4, 'Helped me organize my chemistry lab concepts cleanly.'),
(6, 9, 6, 5, 'Excellent biostatistics tutoring and hypothesis testing tips.');
