<?php
/**
 * Review model for student ratings of completed sessions.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class Review
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function getForTutor(int $tutorId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.id, r.rating, r.comment, r.created_at, u.name AS student_name
             FROM reviews r
             INNER JOIN users u ON u.id = r.student_id
             WHERE r.tutor_id = ?
             ORDER BY r.created_at DESC'
        );
        $stmt->execute([$tutorId]);
        return $stmt->fetchAll();
    }

    public function existsForBooking(int $bookingId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM reviews WHERE booking_id = ?');
        $stmt->execute([$bookingId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function existsForSubscription(int $subscriptionId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM reviews r
             INNER JOIN bookings b ON b.id = r.booking_id
             WHERE b.subscription_id = ?'
        );
        $stmt->execute([$subscriptionId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(int $bookingId, int $studentId, int $tutorId, int $rating, ?string $comment): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO reviews (booking_id, student_id, tutor_id, rating, comment)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $bookingId,
            $studentId,
            $tutorId,
            $rating,
            $comment !== null ? trim($comment) : null,
        ]);
        return (int) $this->db->lastInsertId();
    }

      public function recalculateTutorRating(int $tutorId): void
    {
        // Step 2: this tutor's review count (v) and average rating (R)
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS review_count, COALESCE(AVG(rating), 0) AS avg_rating
             FROM reviews
             WHERE tutor_id = ?'
        );
        $stmt->execute([$tutorId]);
        $tutorData = $stmt->fetch();

        $v = (int) $tutorData['review_count'];
        $R = (float) $tutorData['avg_rating'];

        // Step 3: platform overall average (C)
        $avgStmt = $this->db->prepare('SELECT COALESCE(AVG(rating), 0) FROM reviews');
        $avgStmt->execute();
        $C = (float) $avgStmt->fetchColumn();

        // Step 4: weighted rating
        $m = 5;
        $weighted = (($v / ($v + $m)) * $R) + (($m / ($v + $m)) * $C);
        $weighted = round($weighted, 2);

        // Step 5: update tutor profile
        $stmt = $this->db->prepare(
            'UPDATE tutor_profiles
             SET avg_rating = ?, review_count = ?
             WHERE user_id = ?'
        );
        $stmt->execute([$weighted, $v, $tutorId]);
    }
}
