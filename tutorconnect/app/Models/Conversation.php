<?php
/**
 * Conversation model for booking-based student-tutor messaging.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Conversation extends Model
{
    public const ELIGIBLE_BOOKING_STATUSES = ['pending', 'confirmed', 'completed'];
    public const PRE_SALES_MAX_MESSAGES = 3;

    /**
     * Check whether a student has at least one pending, confirmed, or completed booking with a tutor.
     */
    public function hasQualifyingBooking(int $studentId, int $tutorId): bool
    {
        $stmt = $this->db()->prepare(
            "SELECT 1
             FROM bookings
             WHERE student_id = ?
               AND tutor_id = ?
               AND status IN ('pending', 'confirmed', 'completed')
             LIMIT 1"
        );
        $stmt->execute([$studentId, $tutorId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Check whether a student has a monthly subscription with a tutor (any status except unpaid pending_payment).
     */
    public function hasQualifyingSubscription(int $studentId, int $tutorId): bool
    {
        try {
            $stmt = $this->db()->prepare(
                "SELECT 1
                 FROM subscriptions
                 WHERE student_id = ?
                   AND tutor_id = ?
                   AND status IN ('active', 'completed', 'cancelled', 'expired')
                 LIMIT 1"
            );
            $stmt->execute([$studentId, $tutorId]);
            return (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * True when the student already has a qualifying booking OR paid subscription with the tutor.
     */
    public function hasBookingOrSubscription(int $studentId, int $tutorId): bool
    {
        return $this->hasQualifyingBooking($studentId, $tutorId)
            || $this->hasQualifyingSubscription($studentId, $tutorId);
    }

    /**
     * Evaluate pre-sales messaging state for a conversation.
     * Before subscribing/booking, a student may send up to 3 messages until the tutor replies.
     *
     * @return array{is_pre_sales: bool, student_sent: int, tutor_replied: bool, remaining: ?int, can_student_send: bool}
     */
    public function preSalesStatus(int $conversationId, int $studentId, int $tutorId): array
    {
        if ($this->hasBookingOrSubscription($studentId, $tutorId)) {
            return [
                'is_pre_sales' => false,
                'student_sent' => 0,
                'tutor_replied' => true,
                'remaining' => null,
                'can_student_send' => true,
            ];
        }

        $stmt = $this->db()->prepare(
            'SELECT
                SUM(CASE WHEN sender_id = ? THEN 1 ELSE 0 END) AS student_sent,
                SUM(CASE WHEN sender_id = ? THEN 1 ELSE 0 END) AS tutor_sent
             FROM messages
             WHERE conversation_id = ?'
        );
        $stmt->execute([$studentId, $tutorId, $conversationId]);
        $counts = $stmt->fetch() ?: [];

        $studentSent = (int) ($counts['student_sent'] ?? 0);
        $tutorReplied = ((int) ($counts['tutor_sent'] ?? 0)) > 0;

        if ($tutorReplied) {
            return [
                'is_pre_sales' => true,
                'student_sent' => $studentSent,
                'tutor_replied' => true,
                'remaining' => null,
                'can_student_send' => true,
            ];
        }

        $remaining = max(0, self::PRE_SALES_MAX_MESSAGES - $studentSent);
        return [
            'is_pre_sales' => true,
            'student_sent' => $studentSent,
            'tutor_replied' => false,
            'remaining' => $remaining,
            'can_student_send' => $studentSent < self::PRE_SALES_MAX_MESSAGES,
        ];
    }

    /**
     * Return the most recent booking ID between student and tutor (preferring qualifying statuses).
     */
    public function latestBookingIdForPair(int $studentId, int $tutorId): ?int
    {
        $stmt = $this->db()->prepare(
            "SELECT id
             FROM bookings
             WHERE student_id = ? AND tutor_id = ?
             ORDER BY CASE WHEN status IN ('confirmed', 'pending', 'completed') THEN 0 ELSE 1 END ASC,
                      id DESC
             LIMIT 1"
        );
        $stmt->execute([$studentId, $tutorId]);
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Find a conversation by ID with both participants' profile/status metadata.
     */
    public function findById(int $conversationId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT c.id, c.student_id, c.tutor_id, c.last_message_at, c.created_at,
                    stu.name AS student_name, stu.avatar AS student_avatar, stu.status AS student_status, stu.role AS student_role,
                    tut.name AS tutor_name, tut.avatar AS tutor_avatar, tut.status AS tutor_status, tut.role AS tutor_role
             FROM conversations c
             INNER JOIN users stu ON stu.id = c.student_id
             INNER JOIN users tut ON tut.id = c.tutor_id
             WHERE c.id = ?
             LIMIT 1'
        );
        $stmt->execute([$conversationId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Find a conversation by (student_id, tutor_id).
     */
    public function findByPair(int $studentId, int $tutorId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT c.id, c.student_id, c.tutor_id, c.last_message_at, c.created_at,
                    stu.name AS student_name, stu.avatar AS student_avatar, stu.status AS student_status, stu.role AS student_role,
                    tut.name AS tutor_name, tut.avatar AS tutor_avatar, tut.status AS tutor_status, tut.role AS tutor_role
             FROM conversations c
             INNER JOIN users stu ON stu.id = c.student_id
             INNER JOIN users tut ON tut.id = c.tutor_id
             WHERE c.student_id = ? AND c.tutor_id = ?
             LIMIT 1'
        );
        $stmt->execute([$studentId, $tutorId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Find or atomically create a conversation for an eligible student-tutor pair.
     */
    public function findOrCreateForStudent(int $studentId, int $tutorId): array
    {
        $stmt = $this->db()->prepare(
            'INSERT IGNORE INTO conversations (student_id, tutor_id) VALUES (?, ?)'
        );
        $stmt->execute([$studentId, $tutorId]);

        $conv = $this->findByPair($studentId, $tutorId);
        if (!$conv) {
            throw new \RuntimeException('Failed to open conversation.');
        }
        return $conv;
    }

    /**
     * List all conversations for a user (student or tutor), ordered by latest activity,
     * with last message preview and unread message count.
     */
    public function listForUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT c.id, c.student_id, c.tutor_id, c.last_message_at, c.created_at,
                    stu.name AS student_name, stu.avatar AS student_avatar, stu.status AS student_status,
                    tut.name AS tutor_name, tut.avatar AS tutor_avatar, tut.status AS tutor_status,
                    (SELECT m1.body
                       FROM messages m1
                      WHERE m1.conversation_id = c.id
                      ORDER BY m1.id DESC
                      LIMIT 1) AS last_message_body,
                    (SELECT m2.sender_id
                       FROM messages m2
                      WHERE m2.conversation_id = c.id
                      ORDER BY m2.id DESC
                      LIMIT 1) AS last_message_sender_id,
                    (SELECT m3.created_at
                       FROM messages m3
                      WHERE m3.conversation_id = c.id
                      ORDER BY m3.id DESC
                      LIMIT 1) AS last_message_created_at,
                    (SELECT COUNT(*)
                       FROM messages m4
                      WHERE m4.conversation_id = c.id
                        AND m4.sender_id <> ?
                        AND m4.read_at IS NULL) AS unread_count
             FROM conversations c
             INNER JOIN users stu ON stu.id = c.student_id
             INNER JOIN users tut ON tut.id = c.tutor_id
             WHERE c.student_id = ? OR c.tutor_id = ?
             ORDER BY COALESCE(c.last_message_at, c.created_at) DESC, c.id DESC'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $userId, PDO::PARAM_INT);
        $stmt->bindValue(3, $userId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
