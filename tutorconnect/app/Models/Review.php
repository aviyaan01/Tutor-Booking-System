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

    public static function recalculateTutorRating(int $tutorId): void
    {
        // TODO: Recalculate avg_rating and review_count on tutor_profiles for $tutorId.
    }
}
