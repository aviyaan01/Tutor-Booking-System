-- TutorConnect Session Reminders Re-Runnable Baseline Seed
-- Marks historical bookings (already started/past) as reminder-sent so cron only notifies future confirmed sessions.

USE tutorconnect;

UPDATE bookings b
INNER JOIN availability_slots s ON s.id = b.slot_id
SET b.reminder_24h_sent = COALESCE(b.reminder_24h_sent, UTC_TIMESTAMP()),
    b.reminder_1h_sent = COALESCE(b.reminder_1h_sent, UTC_TIMESTAMP())
WHERE s.start_time <= UTC_TIMESTAMP();
