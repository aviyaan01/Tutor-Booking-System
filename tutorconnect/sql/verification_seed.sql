-- TutorConnect Verification, Institutions & Bangladesh Locations Seed Data
-- Import AFTER database/schema.sql, database/seed.sql, and database/verification.sql.
-- Safe to re-run: truncates ONLY the new verification/location tables and updates seeded tutors.

USE tutorconnect;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE tutor_locations;
TRUNCATE TABLE verification_documents;
TRUNCATE TABLE email_tokens;
TRUNCATE TABLE phone_otps;
TRUNCATE TABLE locations;
TRUNCATE TABLE institutions;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Seeded Institutions (8 rows: universities with email domains + college, school, coaching without domains)
INSERT INTO institutions (id, name, type, email_domain, is_active) VALUES
(1, 'Comilla University', 'university', 'cou.ac.bd', 1),
(2, 'University of Dhaka', 'university', 'du.ac.bd', 1),
(3, 'Bangladesh University of Engineering and Technology (BUET)', 'university', 'buet.ac.bd', 1),
(4, 'Shahjalal University of Science and Technology (SUST)', 'university', 'sust.edu', 1),
(5, 'Chittagong University of Engineering & Technology (CUET)', 'university', 'cuet.ac.bd', 1),
(6, 'Sylhet MC College', 'college', NULL, 1),
(7, 'Comilla Zilla School', 'school', NULL, 1),
(8, 'Udvash Academic & Admission Care', 'coaching', NULL, 1),
(9, 'Rajshahi University of Engineering & Technology (RUET)', 'university', 'ruet.ac.bd', 1);

-- 1b. Seeded Institution Domains (if institution_domains table exists)
INSERT IGNORE INTO institution_domains (institution_id, domain) VALUES
(1, 'cou.ac.bd'),
(1, 'student.cou.ac.bd'),
(2, 'du.ac.bd'),
(3, 'buet.ac.bd'),
(4, 'sust.edu'),
(5, 'cuet.ac.bd'),
(9, 'ruet.ac.bd'),
(9, 'student.ruet.ac.bd');

-- 2. Seeded Locations: 8 Divisions of Bangladesh -> Districts -> Areas/Upazilas
-- Divisions (IDs 1..8)
INSERT INTO locations (id, parent_id, name, level) VALUES
(1, NULL, 'Dhaka', 'division'),
(2, NULL, 'Chattogram', 'division'),
(3, NULL, 'Rajshahi', 'division'),
(4, NULL, 'Khulna', 'division'),
(5, NULL, 'Barishal', 'division'),
(6, NULL, 'Sylhet', 'division'),
(7, NULL, 'Rangpur', 'division'),
(8, NULL, 'Mymensingh', 'division');

-- Districts (IDs 101..110)
INSERT INTO locations (id, parent_id, name, level) VALUES
(101, 1, 'Dhaka', 'district'),
(102, 1, 'Gazipur', 'district'),
(103, 1, 'Narayanganj', 'district'),
(104, 2, 'Chattogram', 'district'),
(105, 2, 'Cumilla', 'district'),
(106, 2, 'Cox''s Bazar', 'district'),
(107, 6, 'Sylhet', 'district'),
(108, 6, 'Moulvibazar', 'district'),
(109, 3, 'Rajshahi', 'district'),
(110, 4, 'Khulna', 'district');

-- Areas / Upazilas (IDs 201..239; 3–6 areas per district)
INSERT INTO locations (id, parent_id, name, level) VALUES
-- Dhaka district (101)
(201, 101, 'Dhanmondi', 'area'),
(202, 101, 'Gulshan', 'area'),
(203, 101, 'Mirpur', 'area'),
(204, 101, 'Uttara', 'area'),
(205, 101, 'Banani', 'area'),
(206, 101, 'Mohammadpur', 'area'),
-- Gazipur district (102)
(207, 102, 'Tongi', 'area'),
(208, 102, 'Joydebpur', 'area'),
(209, 102, 'Kaliakair', 'area'),
-- Narayanganj district (103)
(210, 103, 'Fatullah', 'area'),
(211, 103, 'Siddhirganj', 'area'),
(212, 103, 'Bandar', 'area'),
-- Chattogram district (104)
(213, 104, 'Agrabad', 'area'),
(214, 104, 'Nasirabad', 'area'),
(215, 104, 'Panchlaish', 'area'),
(216, 104, 'GEC Circle', 'area'),
(217, 104, 'Halishahar', 'area'),
-- Cumilla district (105)
(218, 105, 'Kandirpar', 'area'),
(219, 105, 'Kotbari', 'area'),
(220, 105, 'Tomsom Bridge', 'area'),
(221, 105, 'Racecourse', 'area'),
(222, 105, 'Dharmasagar', 'area'),
-- Cox's Bazar district (106)
(223, 106, 'Kolatoli', 'area'),
(224, 106, 'Link Road', 'area'),
(225, 106, 'Chakaria', 'area'),
-- Sylhet district (107)
(226, 107, 'Zindabazar', 'area'),
(227, 107, 'Amberkhana', 'area'),
(228, 107, 'Tilagarh', 'area'),
(229, 107, 'Subid Bazar', 'area'),
(230, 107, 'Shahjalal Upashahar', 'area'),
-- Moulvibazar district (108)
(231, 108, 'Sreemangal', 'area'),
(232, 108, 'Moulvibazar Sadar', 'area'),
(233, 108, 'Kulaura', 'area'),
-- Rajshahi district (109)
(234, 109, 'Shaheb Bazar', 'area'),
(235, 109, 'Motihar', 'area'),
(236, 109, 'Uposhohor', 'area'),
-- Khulna district (110)
(237, 110, 'Sonadanga', 'area'),
(238, 110, 'Khalishpur', 'area'),
(239, 110, 'Daulatpur', 'area');

-- 3. Update seeded verified tutors' contact verification on users (IDs 2..6)
UPDATE users SET phone = '01711000002', email_verified_at = NOW(), phone_verified_at = NOW() WHERE id = 2;
UPDATE users SET phone = '01711000003', email_verified_at = NOW(), phone_verified_at = NOW() WHERE id = 3;
UPDATE users SET phone = '01711000004', email_verified_at = NOW(), phone_verified_at = NOW() WHERE id = 4;
UPDATE users SET phone = '01711000005', email_verified_at = NOW(), phone_verified_at = NOW() WHERE id = 5;
UPDATE users SET phone = '01711000006', email_verified_at = NOW(), phone_verified_at = NOW() WHERE id = 6;

-- 4. Update seeded verified tutor_profiles (mix of teacher & student tutors, Path A & Path B)
-- Tutor 2: Dr. Maya Rahman (Teacher, Comilla University, mode=both, Path A institution email)
UPDATE tutor_profiles
SET tutor_type = 'teacher',
    institution_id = 1,
    institution_other = NULL,
    institution_email = 'maya.rahman@cou.ac.bd',
    institution_email_verified_at = NOW(),
    student_valid_until = NULL,
    teaching_venues = 'tutor_place,public_place,campus',
    is_adult_confirmed = 1,
    verified = 1,
    verification_status = 'verified',
    verification_submitted_at = NOW()
WHERE user_id = 2;

-- Tutor 3: Alex Carter (Teacher, BUET, mode=online, Path A institution email)
UPDATE tutor_profiles
SET tutor_type = 'teacher',
    institution_id = 3,
    institution_other = NULL,
    institution_email = 'alex.carter@buet.ac.bd',
    institution_email_verified_at = NOW(),
    student_valid_until = NULL,
    teaching_venues = NULL,
    is_adult_confirmed = 1,
    verified = 1,
    verification_status = 'verified',
    verification_submitted_at = NOW()
WHERE user_id = 3;

-- Tutor 4: Priya Nair (Student tutor, University of Dhaka, mode=offline, Path A institution email)
UPDATE tutor_profiles
SET tutor_type = 'student',
    institution_id = 2,
    institution_other = NULL,
    institution_email = 'priya.nair@du.ac.bd',
    institution_email_verified_at = NOW(),
    student_valid_until = DATE_ADD(CURDATE(), INTERVAL 2 YEAR),
    teaching_venues = 'student_home,public_place,campus',
    is_adult_confirmed = 1,
    verified = 1,
    verification_status = 'verified',
    verification_submitted_at = NOW()
WHERE user_id = 4;

-- Tutor 5: Jordan Lee (Student tutor, SUST, mode=both, Path A institution email)
UPDATE tutor_profiles
SET tutor_type = 'student',
    institution_id = 4,
    institution_other = NULL,
    institution_email = 'jordan.lee@sust.edu',
    institution_email_verified_at = NOW(),
    student_valid_until = DATE_ADD(CURDATE(), INTERVAL 3 YEAR),
    teaching_venues = 'student_home,public_place,campus',
    is_adult_confirmed = 1,
    verified = 1,
    verification_status = 'verified',
    verification_submitted_at = NOW()
WHERE user_id = 5;

-- Tutor 6: Elena Brooks (Teacher, Sylhet MC College, mode=online, Path B approved ID record)
UPDATE tutor_profiles
SET tutor_type = 'teacher',
    institution_id = 6,
    institution_other = NULL,
    institution_email = NULL,
    institution_email_verified_at = NULL,
    student_valid_until = NULL,
    teaching_venues = NULL,
    is_adult_confirmed = 1,
    verified = 1,
    verification_status = 'verified',
    verification_submitted_at = NOW()
WHERE user_id = 6;

-- Approved Path B verification record for Elena Brooks (file_path NULL simulates post-retention cleanup)
INSERT INTO verification_documents (user_id, doc_type, file_path, original_name, id_hash, id_last4, consent_at, status, reject_reason, reviewed_by, reviewed_at)
VALUES (6, 'teacher_id', NULL, 'mc_college_faculty_id.jpg', NULL, '4821', NOW(), 'approved', NULL, 1, NOW());

-- 5. Assign service areas to offline/both tutors (Tutors 2, 4, 5)
INSERT INTO tutor_locations (tutor_id, location_id) VALUES
-- Tutor 2 (Maya - Cumilla areas)
(2, 218), (2, 219), (2, 221),
-- Tutor 4 (Priya - Dhaka areas)
(4, 201), (4, 202), (4, 206),
-- Tutor 5 (Jordan - Sylhet areas)
(5, 226), (5, 227), (5, 228);
