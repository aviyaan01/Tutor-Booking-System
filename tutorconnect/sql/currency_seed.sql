-- TutorConnect BDT (Taka) Seed Data Update
-- Run AFTER database/currency.sql to update seeded tutor rates, bookings, and courses to realistic Taka values.

USE tutorconnect;

-- 1. Update seeded tutor hourly rates (৳300 – ৳1,500 / hr)
UPDATE tutor_profiles SET hourly_rate = 1200.00 WHERE user_id = 2; -- Dr. Maya Rahman
UPDATE tutor_profiles SET hourly_rate = 800.00  WHERE user_id = 3; -- Alex Carter
UPDATE tutor_profiles SET hourly_rate = 1000.00 WHERE user_id = 4; -- Priya Nair
UPDATE tutor_profiles SET hourly_rate = 600.00  WHERE user_id = 5; -- Jordan Lee
UPDATE tutor_profiles SET hourly_rate = 500.00  WHERE user_id = 6; -- Elena Brooks

-- Normalize any other low USD-scale tutor rates (< 100) to ৳500
UPDATE tutor_profiles SET hourly_rate = 500.00 WHERE hourly_rate < 100.00;

-- 2. Update existing bookings.price to match each tutor's new hourly rate * slot duration
UPDATE bookings b
INNER JOIN availability_slots s ON s.id = b.slot_id
INNER JOIN tutor_profiles tp ON tp.user_id = b.tutor_id
SET b.price = ROUND(tp.hourly_rate * (TIMESTAMPDIFF(MINUTE, s.start_time, s.end_time) / 60.0), 2);

-- 3. Update seeded courses to realistic Taka prices (৳0 for free, ৳1,200 – ৳3,500 for paid)
UPDATE courses SET price = 0.00    WHERE id = 1;
UPDATE courses SET price = 1500.00 WHERE id = 2;
UPDATE courses SET price = 2500.00 WHERE id = 3;
UPDATE courses SET price = 1800.00 WHERE id = 4;
UPDATE courses SET price = 0.00    WHERE id = 5;
UPDATE courses SET price = 3200.00 WHERE id = 6;

-- 4. Sync enrollments.price_paid and payments.amount to match updated course prices
UPDATE enrollments e
INNER JOIN courses c ON c.id = e.course_id
SET e.price_paid = c.price
WHERE e.price_paid > 0;

UPDATE payments p
INNER JOIN courses c ON c.id = p.course_id
SET p.amount = c.price
WHERE p.amount > 0;
