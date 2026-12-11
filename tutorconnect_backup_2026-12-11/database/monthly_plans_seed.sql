-- TutorConnect Monthly Plans & Subscriptions Re-Runnable Seed
-- Safe to run multiple times: uses INSERT IGNORE and deterministic payment reference checks.

USE tutorconnect;

-- 1. Seed 12-class and 15-class monthly plans for 3 seeded tutors (Maya #2, Alex #3, Priya #4)
-- Tutor 1 (Dr. Maya Rahman)
SET @tutor1_id := (SELECT id FROM users WHERE email = 'maya@tutorconnect.local' AND role = 'tutor' LIMIT 1);
INSERT IGNORE INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
SELECT @tutor1_id, 12, 60, 6000.00, 1 FROM DUAL WHERE @tutor1_id IS NOT NULL;
INSERT IGNORE INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
SELECT @tutor1_id, 15, 60, 7200.00, 1 FROM DUAL WHERE @tutor1_id IS NOT NULL;

-- Tutor 2 (Alex Carter)
SET @tutor2_id := (SELECT id FROM users WHERE email = 'alex@tutorconnect.local' AND role = 'tutor' LIMIT 1);
INSERT IGNORE INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
SELECT @tutor2_id, 12, 60, 5400.00, 1 FROM DUAL WHERE @tutor2_id IS NOT NULL;
INSERT IGNORE INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
SELECT @tutor2_id, 15, 90, 8000.00, 1 FROM DUAL WHERE @tutor2_id IS NOT NULL;

-- Tutor 3 (Priya Nair)
SET @tutor3_id := (SELECT id FROM users WHERE email = 'priya@tutorconnect.local' AND role = 'tutor' LIMIT 1);
INSERT IGNORE INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
SELECT @tutor3_id, 12, 45, 4800.00, 1 FROM DUAL WHERE @tutor3_id IS NOT NULL;
INSERT IGNORE INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
SELECT @tutor3_id, 15, 60, 6500.00, 1 FROM DUAL WHERE @tutor3_id IS NOT NULL;

-- 2. Seed 1 active subscription for student Sara (or first active seeded student if renamed) with Tutor 1's 12-class plan
SET @student_id := (
    SELECT id
    FROM users
    WHERE role = 'student' AND status = 'active'
    ORDER BY CASE WHEN email LIKE 'sara%' OR name LIKE 'Sara%' THEN 0 ELSE 1 END, id ASC
    LIMIT 1
);
SET @plan1_id := (
    SELECT id FROM tutor_plans WHERE tutor_id = @tutor1_id AND classes_per_month = 12 LIMIT 1
);
SET @seed_ref := 'SUB-TC-PLAN12-0001';
SET @existing_sub_id := (
    SELECT subscription_id FROM subscription_payments WHERE reference = @seed_ref LIMIT 1
);

-- Insert subscription only if not already seeded
INSERT INTO subscriptions (
    student_id, tutor_id, plan_id, classes_total, classes_completed,
    price, session_minutes, start_date, end_date, status, reschedules_used
)
SELECT @student_id, @tutor1_id, @plan1_id, 12, 3,
       6000.00, 60, DATE_SUB(UTC_DATE(), INTERVAL 10 DAY), DATE_ADD(UTC_DATE(), INTERVAL 28 DAY), 'active', 0
FROM DUAL
WHERE @existing_sub_id IS NULL AND @student_id IS NOT NULL AND @tutor1_id IS NOT NULL AND @plan1_id IS NOT NULL;

SET @active_sub_id := COALESCE(
    @existing_sub_id,
    (SELECT id FROM subscriptions WHERE student_id = @student_id AND tutor_id = @tutor1_id AND plan_id = @plan1_id ORDER BY id DESC LIMIT 1)
);

-- Insert paid subscription_payment record (idempotent via UNIQUE reference)
INSERT IGNORE INTO subscription_payments (subscription_id, student_id, amount, status, reference)
SELECT @active_sub_id, @student_id, 6000.00, 'paid', @seed_ref
FROM DUAL
WHERE @active_sub_id IS NOT NULL AND @student_id IS NOT NULL;

-- 3. Link 3 completed bookings to the seeded active subscription (only when none are linked yet)
SET @linked_count := (
    SELECT COUNT(*) FROM bookings WHERE subscription_id = @active_sub_id
);

-- First create 3 completed past slots/bookings if this subscription has 0 linked bookings
INSERT IGNORE INTO availability_slots (tutor_id, start_time, end_time, status)
SELECT @tutor1_id, CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 9 DAY), ' 10:00:00'), CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 9 DAY), ' 11:00:00'), 'booked'
FROM DUAL WHERE @existing_sub_id IS NULL AND @active_sub_id IS NOT NULL AND @linked_count = 0;

INSERT IGNORE INTO availability_slots (tutor_id, start_time, end_time, status)
SELECT @tutor1_id, CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 6 DAY), ' 10:00:00'), CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 6 DAY), ' 11:00:00'), 'booked'
FROM DUAL WHERE @existing_sub_id IS NULL AND @active_sub_id IS NOT NULL AND @linked_count = 0;

INSERT IGNORE INTO availability_slots (tutor_id, start_time, end_time, status)
SELECT @tutor1_id, CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 3 DAY), ' 10:00:00'), CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 3 DAY), ' 11:00:00'), 'booked'
FROM DUAL WHERE @existing_sub_id IS NULL AND @active_sub_id IS NOT NULL AND @linked_count = 0;

INSERT INTO bookings (student_id, tutor_id, slot_id, subscription_id, status, price, active_slot_id)
SELECT @student_id, @tutor1_id, s.id, @active_sub_id, 'completed', 500.00, NULL
FROM availability_slots s
WHERE @existing_sub_id IS NULL
  AND @active_sub_id IS NOT NULL
  AND @linked_count = 0
  AND s.tutor_id = @tutor1_id
  AND s.start_time IN (
      CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 9 DAY), ' 10:00:00'),
      CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 6 DAY), ' 10:00:00'),
      CONCAT(DATE_SUB(UTC_DATE(), INTERVAL 3 DAY), ' 10:00:00')
  )
  AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.slot_id = s.id);
