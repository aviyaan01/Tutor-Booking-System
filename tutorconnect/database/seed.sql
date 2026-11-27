-- TutorConnect Seed Data
-- Demo password for ALL accounts below: Password123!
-- Hash generated via PHP password_hash('Password123!', PASSWORD_DEFAULT)

USE tutorconnect;

INSERT INTO users (id, name, email, password_hash, role, is_active) VALUES
(1, 'Admin User', 'admin@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'admin', 1),
(2, 'Dr. Maya Rahman', 'maya@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'tutor', 1),
(3, 'Alex Carter', 'alex@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'tutor', 1),
(4, 'Priya Nair', 'priya@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'tutor', 1),
(5, 'Jordan Lee', 'jordan@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'tutor', 1),
(6, 'Sara Ahmed', 'sara@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'student', 1),
(7, 'Liam OConnor', 'liam@tutorconnect.local', '$2y$10$D98jm5qkEYzLMwBm0Ce/muyMgzXgQrONnCx5IHhtKpLJQbSmwNNPO', 'student', 1);

INSERT INTO subjects (id, name, description, is_active) VALUES
(1, 'Mathematics', 'Calculus, Linear Algebra, Statistics, and Discrete Math', 1),
(2, 'Computer Science', 'Data Structures, Algorithms, PHP, Python, and Web Development', 1),
(3, 'Physics', 'Classical Mechanics, Electromagnetism, and Thermodynamics', 1),
(4, 'English Writing', 'Academic essays, research writing, and grammar', 1),
(5, 'Chemistry', 'Organic, Inorganic, and General Chemistry', 1),
(6, 'Economics', 'Microeconomics, Macroeconomics, and Econometrics', 1);

-- 3 verified tutors + 1 unverified tutor (for Admin verification workflow demo)
INSERT INTO tutor_profiles (user_id, bio, hourly_rate, teaching_mode, location, avatar_path, is_verified) VALUES
(2, 'PhD in Applied Mathematics with 8 years of university tutoring experience. Specializes in Calculus and Linear Algebra.', 45.00, 'both', 'Dhaka / Online', NULL, 1),
(3, 'Full-stack software engineer helping CS students master algorithms, databases, and PHP/JS web projects.', 35.00, 'online', 'Remote', NULL, 1),
(4, 'Physics & Chemistry tutor focusing on intuitive problem-solving and exam preparation.', 30.00, 'in_person', 'Campus Library / Downtown', NULL, 1),
(5, 'Graduate Economics & Writing coach. Waiting for admin verification.', 25.00, 'both', 'Student Center', NULL, 0);

INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES
(2, 1), (2, 3),
(3, 2), (3, 1),
(4, 3), (4, 5),
(5, 6), (5, 4);

-- Weekly recurring availability (1=Mon .. 7=Sun)
INSERT INTO tutor_availability (tutor_id, day_of_week, start_time, end_time, is_active) VALUES
-- Dr. Maya Rahman: Mon, Wed, Fri 09:00-12:00 & Tue 14:00-17:00
(2, 1, '09:00:00', '12:00:00', 1),
(2, 2, '14:00:00', '17:00:00', 1),
(2, 3, '09:00:00', '12:00:00', 1),
(2, 5, '09:00:00', '12:00:00', 1),
-- Alex Carter: Mon, Tue, Thu, Sat 10:00-14:00
(3, 1, '10:00:00', '14:00:00', 1),
(3, 2, '10:00:00', '14:00:00', 1),
(3, 4, '10:00:00', '14:00:00', 1),
(3, 6, '10:00:00', '14:00:00', 1),
-- Priya Nair: Wed, Thu, Fri, Sun 13:00-17:00
(4, 3, '13:00:00', '17:00:00', 1),
(4, 4, '13:00:00', '17:00:00', 1),
(4, 5, '13:00:00', '17:00:00', 1),
(4, 7, '13:00:00', '17:00:00', 1),
-- Jordan Lee: Mon, Wed 15:00-18:00
(5, 1, '15:00:00', '18:00:00', 1),
(5, 3, '15:00:00', '18:00:00', 1);

-- Past completed bookings (for ratings & admin stats) + upcoming pending/accepted bookings
INSERT INTO bookings (id, student_id, tutor_id, subject_id, booking_date, start_time, end_time, mode, hourly_rate, notes, status, active_lock) VALUES
(1, 6, 2, 1, DATE_SUB(CURDATE(), INTERVAL 10 DAY), '09:00:00', '10:00:00', 'online', 45.00, 'Need help with eigenvalues', 'completed', 1),
(2, 7, 2, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), '10:00:00', '11:00:00', 'in_person', 45.00, 'Multivariable calculus review', 'completed', 1),
(3, 6, 3, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), '11:00:00', '12:00:00', 'online', 35.00, 'PDO transactions and MVC', 'completed', 1),
(4, 7, 4, 5, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '14:00:00', '15:00:00', 'in_person', 30.00, 'Organic reaction mechanisms', 'completed', 1),
(5, 6, 3, 2, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '10:00:00', '11:00:00', 'online', 35.00, 'Algorithm complexity prep', 'pending', 1),
(6, 7, 2, 3, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '09:00:00', '10:00:00', 'online', 45.00, 'Electromagnetism lab prep', 'accepted', 1),
(7, 6, 4, 3, DATE_SUB(CURDATE(), INTERVAL 12 DAY), '15:00:00', '16:00:00', 'in_person', 30.00, 'Cancelled session example', 'cancelled', NULL);

INSERT INTO reviews (booking_id, student_id, tutor_id, rating, comment) VALUES
(1, 6, 2, 5, 'Very clear explanations of linear algebra concepts.'),
(2, 7, 2, 5, 'Great pacing and helpful practice problems.'),
(3, 6, 3, 4, 'Practical debugging walkthrough, learned a lot.'),
(4, 7, 4, 4, 'Patient and well-organized chemistry session.');
