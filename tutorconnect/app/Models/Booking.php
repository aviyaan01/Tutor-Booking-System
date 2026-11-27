<?php
/**
 * Booking model for student/tutor lists and admin analytics.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class Booking
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getForStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT b.id, b.tutor_id, b.subject_id, b.booking_date, b.start_time, b.end_time,
                    b.mode, b.hourly_rate, b.notes, b.status, b.created_at,
                    u.name AS tutor_name, s.name AS subject_name,
                    r.id AS review_id, r.rating AS review_rating
             FROM bookings b
             INNER JOIN users u ON u.id = b.tutor_id
             INNER JOIN subjects s ON s.id = b.subject_id
             LEFT JOIN reviews r ON r.booking_id = b.id
             WHERE b.student_id = ?
             ORDER BY b.booking_date DESC, b.start_time DESC'
        );
        $stmt->execute([$studentId]);
        return $stmt->fetchAll();
    }

    public function getForTutor(int $tutorId): array
    {
        $stmt = $this->db->prepare(
            'SELECT b.id, b.student_id, b.subject_id, b.booking_date, b.start_time, b.end_time,
                    b.mode, b.hourly_rate, b.notes, b.status, b.created_at,
                    u.name AS student_name, u.email AS student_email, s.name AS subject_name
             FROM bookings b
             INNER JOIN users u ON u.id = b.student_id
             INNER JOIN subjects s ON s.id = b.subject_id
             WHERE b.tutor_id = ?
             ORDER BY b.booking_date DESC, b.start_time DESC'
        );
        $stmt->execute([$tutorId]);
        return $stmt->fetchAll();
    }

    public function getOccupiedSlotsForDate(int $tutorId, string $date): array
    {
        $stmt = $this->db->prepare(
            'SELECT start_time, end_time
             FROM bookings
             WHERE tutor_id = ?
               AND booking_date = ?
               AND status IN ("pending", "accepted", "completed")'
        );
        $stmt->execute([$tutorId, $date]);
        return $stmt->fetchAll();
    }

    public function getAdminStats(): array
    {
        $usersCount = $this->db->query(
            'SELECT role, COUNT(*) AS total FROM users GROUP BY role'
        )->fetchAll();

        $tutorCounts = $this->db->query(
            'SELECT
                SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) AS verified_tutors,
                SUM(CASE WHEN is_verified = 0 THEN 1 ELSE 0 END) AS pending_tutors
             FROM tutor_profiles'
        )->fetch() ?: ['verified_tutors' => 0, 'pending_tutors' => 0];

        $statusCounts = $this->db->query(
            'SELECT status, COUNT(*) AS total FROM bookings GROUP BY status'
        )->fetchAll();

        $subjectCounts = $this->db->query(
            'SELECT s.name, COUNT(b.id) AS total
             FROM subjects s
             LEFT JOIN bookings b ON b.subject_id = s.id
             GROUP BY s.id, s.name
             ORDER BY total DESC, s.name ASC
             LIMIT 8'
        )->fetchAll();

        $revenueRow = $this->db->query(
            'SELECT COALESCE(SUM(hourly_rate), 0) AS completed_value
             FROM bookings
             WHERE status IN ("accepted", "completed")'
        )->fetch();

        return [
            'roles' => $usersCount,
            'verified_tutors' => (int) ($tutorCounts['verified_tutors'] ?? 0),
            'pending_tutors' => (int) ($tutorCounts['pending_tutors'] ?? 0),
            'bookings_by_status' => $statusCounts,
            'bookings_by_subject' => $subjectCounts,
            'estimated_revenue' => (float) ($revenueRow['completed_value'] ?? 0),
        ];
    }
}
