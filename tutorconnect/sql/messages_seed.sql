-- TutorConnect Booking-Based Messaging Re-Runnable Seed
-- Seeds one sample conversation + two messages for the first qualifying active student-tutor booking pair.

USE tutorconnect;

-- Create a conversation for the first qualifying booking pair (student_id=7, tutor_id=2 if present)
INSERT IGNORE INTO conversations (student_id, tutor_id, last_message_at)
SELECT b.student_id, b.tutor_id, UTC_TIMESTAMP()
FROM bookings b
INNER JOIN users stu ON stu.id = b.student_id AND stu.role = 'student' AND stu.status = 'active'
INNER JOIN users tut ON tut.id = b.tutor_id AND tut.role = 'tutor' AND tut.status = 'active'
WHERE b.status IN ('pending', 'confirmed', 'completed')
ORDER BY b.id ASC
LIMIT 1;

SET @seed_conv_id := (
    SELECT c.id
    FROM conversations c
    ORDER BY c.id ASC
    LIMIT 1
);
SET @seed_stu_id := (
    SELECT c.student_id
    FROM conversations c
    WHERE c.id = @seed_conv_id
    LIMIT 1
);
SET @seed_tut_id := (
    SELECT c.tutor_id
    FROM conversations c
    WHERE c.id = @seed_conv_id
    LIMIT 1
);
SET @existing_msg_count := (
    SELECT COUNT(*)
    FROM messages
    WHERE conversation_id = @seed_conv_id
);

INSERT INTO messages (conversation_id, sender_id, body, read_at, created_at)
SELECT @seed_conv_id, @seed_stu_id, 'Hi! Looking forward to our upcoming session. Could we review calculus integration problems?', UTC_TIMESTAMP(), DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
FROM DUAL
WHERE @seed_conv_id IS NOT NULL AND @existing_msg_count = 0;

INSERT INTO messages (conversation_id, sender_id, body, read_at, created_at)
SELECT @seed_conv_id, @seed_tut_id, 'Sure thing! Bring any practice exercises you want to work through and we will cover them step by step.', NULL, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)
FROM DUAL
WHERE @seed_conv_id IS NOT NULL AND @existing_msg_count = 0;

UPDATE conversations c
SET c.last_message_at = (
    SELECT MAX(m.created_at) FROM messages m WHERE m.conversation_id = c.id
)
WHERE c.id = @seed_conv_id
  AND EXISTS (SELECT 1 FROM messages m WHERE m.conversation_id = c.id);
