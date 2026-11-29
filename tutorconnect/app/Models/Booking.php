<?php
/**
 * Booking model with state-machine transitions and paginated student/tutor finders.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use App\Exceptions\InvalidTransitionException;
use PDO;
use RuntimeException;

class Booking extends Model
{
    public const VALID_STATUSES = [
        'pending',
        'confirmed',
        'completed',
        'cancelled',
        'rejected',
    ];

    /**
     * Allowed state transitions:
     *   pending   -> confirmed | rejected | cancelled
     *   confirmed -> completed | cancelled
     *   all other transitions are invalid.
     */
    public const ALLOWED_TRANSITIONS = [
        'pending' => ['confirmed', 'rejected', 'cancelled'],
        'confirmed' => ['completed', 'cancelled'],
    ];

    private const SLOT_RELEASING_STATUSES = [
        'cancelled',
        'rejected',
        'completed',
    ];

    public static function allowedTransitions(): array
    {
        return self::ALLOWED_TRANSITIONS;
    }

    public static function canTransition(string $fromStatus, string $toStatus): bool
    {
        $from = strtolower(trim($fromStatus));
        $to = strtolower(trim($toStatus));
        $allowed = self::ALLOWED_TRANSITIONS[$from] ?? [];
        return in_array($to, $allowed, true);
    }

    /**
     * Validate and apply a booking status transition.
     * Clears active_slot_id (sets to NULL) when transitioning to cancelled, rejected, or completed.
     *
     * @throws InvalidTransitionException
     * @throws RuntimeException
     */
    public function transition(int $bookingId, string $newStatus): array
    {
        $targetStatus = strtolower(trim($newStatus));
        $booking = $this->findById($bookingId);
        if (!$booking) {
            throw new RuntimeException("Booking #{$bookingId} not found.", 404);
        }

        $currentStatus = (string) $booking['status'];
        if (!self::canTransition($currentStatus, $targetStatus)) {
            throw new InvalidTransitionException(
                "Invalid booking transition from '{$currentStatus}' to '{$targetStatus}'."
            );
        }

        if (in_array($targetStatus, self::SLOT_RELEASING_STATUSES, true)) {
            $stmt = $this->db()->prepare(
                'UPDATE bookings
                 SET status = ?, active_slot_id = NULL
                 WHERE id = ? AND status = ?'
            );
        } else {
            $stmt = $this->db()->prepare(
                'UPDATE bookings
                 SET status = ?
                 WHERE id = ? AND status = ?'
            );
        }

        $stmt->execute([$targetStatus, $bookingId, $currentStatus]);
        if ($stmt->rowCount() === 0) {
            throw new InvalidTransitionException(
                "Booking #{$bookingId} status changed concurrently and could not transition to '{$targetStatus}'."
            );
        }

        return $this->findById($bookingId) ?? $booking;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT b.id, b.student_id, b.tutor_id, b.slot_id, b.status,
                    b.price,
                    CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END AS meeting_link,
                    b.active_slot_id, b.created_at,
                    s.start_time, s.end_time, s.status AS slot_status,
                    stu.name AS student_name, stu.email AS student_email, stu.avatar AS student_avatar,
                    tut.name AS tutor_name, tut.email AS tutor_email, tut.avatar AS tutor_avatar,
                    r.id AS review_id, r.rating AS review_rating
             FROM bookings b
             INNER JOIN availability_slots s ON s.id = b.slot_id
             INNER JOIN users stu ON stu.id = b.student_id
             INNER JOIN users tut ON tut.id = b.tutor_id
             LEFT JOIN reviews r ON r.booking_id = b.id
             WHERE b.id = ?
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Paginated bookings for a student, optionally filtered by status.
     *
     * @return array{items: array<int, array<string, mixed>>, page: int, per_page: int, total: int, total_pages: int}
     */
    public function forStudent(int $studentId, ?string $status = null, int $page = 1, int $perPage = 10): array
    {
        return $this->findPaginatedByParty('b.student_id', $studentId, $status, $page, $perPage);
    }

    /**
     * Paginated bookings for a tutor, optionally filtered by status.
     *
     * @return array{items: array<int, array<string, mixed>>, page: int, per_page: int, total: int, total_pages: int}
     */
    public function forTutor(int $tutorId, ?string $status = null, int $page = 1, int $perPage = 10): array
    {
        return $this->findPaginatedByParty('b.tutor_id', $tutorId, $status, $page, $perPage);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, page: int, per_page: int, total: int, total_pages: int}
     */
    private function findPaginatedByParty(
        string $partyColumn,
        int $userId,
        ?string $status,
        int $page,
        int $perPage
    ): array {
        $allowedColumns = ['b.student_id', 'b.tutor_id'];
        if (!in_array($partyColumn, $allowedColumns, true)) {
            throw new RuntimeException('Invalid booking party column.');
        }

        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $where = ["{$partyColumn} = ?"];
        $params = [$userId];

        $cleanStatus = $status !== null ? strtolower(trim($status)) : '';
        if ($cleanStatus !== '') {
            if (!in_array($cleanStatus, self::VALID_STATUSES, true)) {
                return [
                    'items' => [],
                    'page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'total_pages' => 1,
                ];
            }
            $where[] = 'b.status = ?';
            $params[] = $cleanStatus;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->db()->prepare("SELECT COUNT(*) FROM bookings b WHERE {$whereSql}");
        foreach ($params as $idx => $val) {
            $countStmt->bindValue($idx + 1, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT b.id, b.student_id, b.tutor_id, b.slot_id, b.status,
                       b.price,
                       CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END AS meeting_link,
                       b.active_slot_id, b.created_at,
                       s.start_time, s.end_time, s.status AS slot_status,
                       stu.name AS student_name, stu.avatar AS student_avatar,
                       tut.name AS tutor_name, tut.avatar AS tutor_avatar,
                       r.id AS review_id, r.rating AS review_rating
                FROM bookings b
                INNER JOIN availability_slots s ON s.id = b.slot_id
                INNER JOIN users stu ON stu.id = b.student_id
                INNER JOIN users tut ON tut.id = b.tutor_id
                LEFT JOIN reviews r ON r.booking_id = b.id
                WHERE {$whereSql}
                ORDER BY s.start_time DESC, b.id DESC
                LIMIT ? OFFSET ?";

        $stmt = $this->db()->prepare($sql);
        $i = 1;
        foreach ($params as $val) {
            $stmt->bindValue($i++, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($i, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    public function getAdminStats(): array
    {
        $usersCount = $this->db()->query(
            'SELECT role, COUNT(*) AS total FROM users GROUP BY role'
        )->fetchAll();

        $tutorCounts = $this->db()->query(
            'SELECT
                SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) AS verified_tutors,
                SUM(CASE WHEN verified = 0 THEN 1 ELSE 0 END) AS pending_tutors
             FROM tutor_profiles'
        )->fetch() ?: ['verified_tutors' => 0, 'pending_tutors' => 0];

        $statusCounts = $this->db()->query(
            'SELECT status, COUNT(*) AS total FROM bookings GROUP BY status'
        )->fetchAll();

        $revenueRow = $this->db()->query(
            'SELECT COALESCE(SUM(price), 0) AS completed_value
             FROM bookings
             WHERE status IN ("confirmed", "completed")'
        )->fetch();

        return [
            'roles' => $usersCount,
            'verified_tutors' => (int) ($tutorCounts['verified_tutors'] ?? 0),
            'pending_tutors' => (int) ($tutorCounts['pending_tutors'] ?? 0),
            'bookings_by_status' => $statusCounts,
            'bookings_by_subject' => [],
            'estimated_revenue' => (float) ($revenueRow['completed_value'] ?? 0),
        ];
    }
}
