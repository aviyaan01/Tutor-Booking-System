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
        $hasLoc = $this->hasLocationSchema();
        $hasSubjects = $this->hasSubjectSchema();
        $locCols = $hasLoc
            ? ", b.venue_type, b.location_id,
               CASE WHEN b.status IN ('confirmed', 'completed') THEN b.meeting_place ELSE NULL END AS meeting_place,
               loc_a.name AS area_name, loc_d.name AS district_name, loc_v.name AS division_name"
            : '';
        $subjectCol = $hasSubjects
            ? ", (SELECT sub.name
                    FROM tutor_subjects ts
                    INNER JOIN subjects sub ON sub.id = ts.subject_id
                   WHERE ts.tutor_id = b.tutor_id
                   ORDER BY sub.name ASC
                   LIMIT 1) AS subject_name"
            : '';
        $locJoins = $hasLoc
            ? "LEFT JOIN locations loc_a ON loc_a.id = b.location_id
               LEFT JOIN locations loc_d ON loc_a.parent_id = loc_d.id
               LEFT JOIN locations loc_v ON loc_d.parent_id = loc_v.id"
            : '';

        $stmt = $this->db()->prepare(
            "SELECT b.id, b.student_id, b.tutor_id, b.slot_id, b.status,
                    b.price,
                    CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END AS meeting_link,
                    b.active_slot_id, b.created_at,
                    s.start_time, s.end_time, s.status AS slot_status,
                    stu.name AS student_name, stu.email AS student_email, stu.avatar AS student_avatar,
                    tut.name AS tutor_name, tut.email AS tutor_email, tut.avatar AS tutor_avatar,
                    r.id AS review_id, r.rating AS review_rating{$locCols}{$subjectCol}
             FROM bookings b
             INNER JOIN availability_slots s ON s.id = b.slot_id
             INNER JOIN users stu ON stu.id = b.student_id
             INNER JOIN users tut ON tut.id = b.tutor_id
             LEFT JOIN reviews r ON r.booking_id = b.id
             {$locJoins}
             WHERE b.id = ?
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->enrichLocationRow($row) : null;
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
     * Return categorized bookings and summary stats for the student dashboard.
     *
     * @return array{
     *   stats: array{upcoming: int, pending: int, completed: int, total_spent: float},
     *   upcoming: array<int, array<string, mixed>>,
     *   pending: array<int, array<string, mixed>>,
     *   past: array<int, array<string, mixed>>
     * }
     */
    public function getDashboardForStudent(int $studentId): array
    {
        $data = $this->getDashboardByParty('b.student_id', $studentId);
        return [
            'stats' => [
                'upcoming' => $data['stats']['upcoming'],
                'pending' => $data['stats']['pending'],
                'completed' => $data['stats']['completed'],
                'total_spent' => $data['stats']['total_amount'],
            ],
            'upcoming' => $data['upcoming'],
            'pending' => $data['pending'],
            'past' => $data['past'],
        ];
    }

    /**
     * Return categorized bookings and summary stats for the tutor dashboard.
     *
     * @return array{
     *   stats: array{pending: int, upcoming: int, completed: int, total_earnings: float},
     *   pending: array<int, array<string, mixed>>,
     *   upcoming: array<int, array<string, mixed>>,
     *   past: array<int, array<string, mixed>>
     * }
     */
    public function getDashboardForTutor(int $tutorId): array
    {
        $data = $this->getDashboardByParty('b.tutor_id', $tutorId);
        return [
            'stats' => [
                'pending' => $data['stats']['pending'],
                'upcoming' => $data['stats']['upcoming'],
                'completed' => $data['stats']['completed'],
                'total_earnings' => $data['stats']['total_amount'],
            ],
            'pending' => $data['pending'],
            'upcoming' => $data['upcoming'],
            'past' => $data['past'],
        ];
    }

    /**
     * @return array{
     *   stats: array{upcoming: int, pending: int, completed: int, total_amount: float},
     *   upcoming: array<int, array<string, mixed>>,
     *   pending: array<int, array<string, mixed>>,
     *   past: array<int, array<string, mixed>>
     * }
     */
    private function getDashboardByParty(string $partyColumn, int $userId): array
    {
        $allowedColumns = ['b.student_id', 'b.tutor_id'];
        if (!in_array($partyColumn, $allowedColumns, true)) {
            throw new RuntimeException('Invalid booking party column.');
        }

        $hasLoc = $this->hasLocationSchema();
        $hasSubjects = $this->hasSubjectSchema();
        $locCols = $hasLoc
            ? ", b.venue_type, b.location_id,
               CASE WHEN b.status IN ('confirmed', 'completed') THEN b.meeting_place ELSE NULL END AS meeting_place,
               loc_a.name AS area_name, loc_d.name AS district_name, loc_v.name AS division_name"
            : '';
        $subjectCol = $hasSubjects
            ? ", (SELECT sub.name
                    FROM tutor_subjects ts
                    INNER JOIN subjects sub ON sub.id = ts.subject_id
                   WHERE ts.tutor_id = b.tutor_id
                   ORDER BY sub.name ASC
                   LIMIT 1) AS subject_name"
            : '';
        $locJoins = $hasLoc
            ? "LEFT JOIN locations loc_a ON loc_a.id = b.location_id
               LEFT JOIN locations loc_d ON loc_a.parent_id = loc_d.id
               LEFT JOIN locations loc_v ON loc_d.parent_id = loc_v.id"
            : '';

        $stmt = $this->db()->prepare(
            "SELECT b.id, b.student_id, b.tutor_id, b.slot_id, b.status,
                    b.price,
                    CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END AS meeting_link,
                    b.active_slot_id, b.created_at,
                    s.start_time, s.end_time, s.status AS slot_status,
                    stu.name AS student_name, stu.email AS student_email, stu.avatar AS student_avatar,
                    tut.name AS tutor_name, tut.email AS tutor_email, tut.avatar AS tutor_avatar,
                    r.id AS review_id, r.rating AS review_rating{$locCols}{$subjectCol}
             FROM bookings b
             INNER JOIN availability_slots s ON s.id = b.slot_id
             INNER JOIN users stu ON stu.id = b.student_id
             INNER JOIN users tut ON tut.id = b.tutor_id
             LEFT JOIN reviews r ON r.booking_id = b.id
             {$locJoins}
             WHERE {$partyColumn} = ?
             ORDER BY s.start_time ASC, b.id ASC"
        );
        $stmt->execute([$userId]);
        $rows = array_map([$this, 'enrichLocationRow'], $stmt->fetchAll());

        $stats = [
            'upcoming' => 0,
            'pending' => 0,
            'completed' => 0,
            'total_amount' => 0.0,
        ];
        $upcoming = [];
        $pending = [];
        $past = [];

        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if ($status === 'confirmed') {
                $stats['upcoming']++;
                $upcoming[] = $row;
            } elseif ($status === 'pending') {
                $stats['pending']++;
                $pending[] = $row;
            } elseif ($status === 'completed') {
                $stats['completed']++;
                $stats['total_amount'] += (float) ($row['price'] ?? 0);
                $past[] = $row;
            } else {
                $past[] = $row;
            }
        }

        // Order past bookings newest first
        usort($past, static function (array $a, array $b): int {
            return strcmp((string) ($b['start_time'] ?? ''), (string) ($a['start_time'] ?? ''));
        });

        return [
            'stats' => $stats,
            'upcoming' => $upcoming,
            'pending' => $pending,
            'past' => $past,
        ];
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

        $hasLoc = $this->hasLocationSchema();
        $locCols = $hasLoc
            ? ", b.venue_type, b.location_id,
               CASE WHEN b.status IN ('confirmed', 'completed') THEN b.meeting_place ELSE NULL END AS meeting_place,
               loc_a.name AS area_name, loc_d.name AS district_name, loc_v.name AS division_name"
            : '';
        $locJoins = $hasLoc
            ? "LEFT JOIN locations loc_a ON loc_a.id = b.location_id
               LEFT JOIN locations loc_d ON loc_d.id = loc_a.parent_id
               LEFT JOIN locations loc_v ON loc_v.id = loc_d.parent_id"
            : '';

        $sql = "SELECT b.id, b.student_id, b.tutor_id, b.slot_id, b.status,
                       b.price,
                       CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END AS meeting_link,
                       b.active_slot_id, b.created_at,
                       s.start_time, s.end_time, s.status AS slot_status,
                       stu.name AS student_name, stu.avatar AS student_avatar,
                       tut.name AS tutor_name, tut.avatar AS tutor_avatar,
                       r.id AS review_id, r.rating AS review_rating{$locCols}
                FROM bookings b
                INNER JOIN availability_slots s ON s.id = b.slot_id
                INNER JOIN users stu ON stu.id = b.student_id
                INNER JOIN users tut ON tut.id = b.tutor_id
                LEFT JOIN reviews r ON r.booking_id = b.id
                {$locJoins}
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
            'items' => array_map([$this, 'enrichLocationRow'], $stmt->fetchAll()),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    private function hasLocationSchema(): bool
    {
        try {
            $stmt = $this->db()->prepare('SELECT venue_type, location_id, meeting_place FROM bookings LIMIT 1');
            $stmt->execute();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function hasSubjectSchema(): bool
    {
        try {
            $stmt = $this->db()->prepare('SELECT tutor_id FROM tutor_subjects LIMIT 1');
            $stmt->execute();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Load booking details needed for RFC 5545 calendar export (GET /bookings/{id}/calendar.ics).
     */
    public function findForCalendar(int $bookingId): ?array
    {
        $hasLoc = $this->hasLocationSchema();
        $hasSub = $this->hasSubjectSchema();
        $locCols = $hasLoc
            ? ", b.venue_type, b.location_id,
               CASE WHEN b.status IN ('confirmed', 'completed') THEN b.meeting_place ELSE NULL END AS meeting_place,
               loc_a.name AS area_name, loc_d.name AS district_name, loc_v.name AS division_name"
            : '';
        $locJoins = $hasLoc
            ? "LEFT JOIN locations loc_a ON loc_a.id = b.location_id
               LEFT JOIN locations loc_d ON loc_a.parent_id = loc_d.id
               LEFT JOIN locations loc_v ON loc_d.parent_id = loc_v.id"
            : '';
        $subCol = $hasSub
            ? ", (SELECT sub.name
                    FROM tutor_subjects ts
                    INNER JOIN subjects sub ON sub.id = ts.subject_id
                   WHERE ts.tutor_id = b.tutor_id
                   ORDER BY sub.name ASC
                   LIMIT 1) AS subject_name"
            : '';

        $stmt = $this->db()->prepare(
            "SELECT b.id, b.student_id, b.tutor_id, b.status,
                    CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END AS meeting_link,
                    s.start_time, s.end_time,
                    stu.name AS student_name, stu.email AS student_email,
                    tut.name AS tutor_name, tut.email AS tutor_email{$locCols}{$subCol}
             FROM bookings b
             INNER JOIN availability_slots s ON s.id = b.slot_id
             INNER JOIN users stu ON stu.id = b.student_id
             INNER JOIN users tut ON tut.id = b.tutor_id
             {$locJoins}
             WHERE b.id = ?
             LIMIT 1"
        );
        $stmt->execute([$bookingId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return $this->enrichLocationRow($row);
    }

    private function enrichLocationRow(array $row): array
    {
        $rawParts = array_filter([
            $row['division_name'] ?? null,
            $row['district_name'] ?? null,
            $row['area_name'] ?? null,
        ], static fn($v): bool => is_string($v) && trim($v) !== '');

        $parts = [];
        foreach ($rawParts as $part) {
            if (empty($parts) || end($parts) !== $part) {
                $parts[] = $part;
            }
        }
        $row['area_path'] = !empty($parts) ? implode(' > ', $parts) : null;
        return $row;
    }

    /**
     * Platform-wide admin statistics computed strictly via PDO prepared statements.
     *
     * @return array{
     *   total_students: int,
     *   total_tutors: int,
     *   pending_verifications: int,
     *   verified_tutors: int,
     *   active_bookings: int,
     *   completed_bookings: int,
     *   total_revenue: float,
     *   bookings_per_day: array<int, array{date: string, count: int}>,
     *   bookings_by_status: array<int, array{status: string, count: int}>
     * }
     */
    public function getAdminStats(?string $todayDate = null): array
    {
        $roleStmt = $this->db()->prepare('SELECT COUNT(*) FROM users WHERE role = ?');

        $roleStmt->execute(['student']);
        $totalStudents = (int) $roleStmt->fetchColumn();

        $roleStmt->execute(['tutor']);
        $totalTutors = (int) $roleStmt->fetchColumn();

        $verStmt = $this->db()->prepare(
            'SELECT COUNT(*)
             FROM tutor_profiles tp
             INNER JOIN users u ON u.id = tp.user_id
             WHERE u.role = ? AND tp.verified = ?'
        );
        $verStmt->execute(['tutor', 0]);
        $pendingVerifications = (int) $verStmt->fetchColumn();

        $verStmt->execute(['tutor', 1]);
        $verifiedTutors = (int) $verStmt->fetchColumn();

        $activeStmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM bookings WHERE status IN (?, ?)'
        );
        $activeStmt->execute(['pending', 'confirmed']);
        $activeBookings = (int) $activeStmt->fetchColumn();

        $completedStmt = $this->db()->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(price), 0) AS revenue
             FROM bookings
             WHERE status = ?'
        );
        $completedStmt->execute(['completed']);
        $completedRow = $completedStmt->fetch() ?: ['total' => 0, 'revenue' => 0];
        $completedBookings = (int) ($completedRow['total'] ?? 0);
        $totalRevenue = round((float) ($completedRow['revenue'] ?? 0), 2);

        $statusStmt = $this->db()->prepare(
            'SELECT status, COUNT(*) AS total FROM bookings GROUP BY status'
        );
        $statusStmt->execute();
        $rawStatusRows = $statusStmt->fetchAll();
        $statusMap = [];
        foreach ($rawStatusRows as $row) {
            $statusMap[(string) ($row['status'] ?? '')] = (int) ($row['total'] ?? 0);
        }
        $bookingsByStatus = [];
        foreach (self::VALID_STATUSES as $st) {
            $bookingsByStatus[] = [
                'status' => $st,
                'count' => $statusMap[$st] ?? 0,
            ];
        }

        // Last 14 days (inclusive of today) with zero-filled days
        $endDate = new \DateTimeImmutable($todayDate ?? date('Y-m-d'));
        $startDate = $endDate->modify('-13 days');
        $startBoundary = $startDate->format('Y-m-d') . ' 00:00:00';
        $endBoundary = $endDate->format('Y-m-d') . ' 23:59:59';

        $dailyStmt = $this->db()->prepare(
            'SELECT DATE(created_at) AS booking_day, COUNT(*) AS total
             FROM bookings
             WHERE created_at >= ? AND created_at <= ?
             GROUP BY DATE(created_at)
             ORDER BY booking_day ASC'
        );
        $dailyStmt->execute([$startBoundary, $endBoundary]);
        $rawDailyRows = $dailyStmt->fetchAll();
        $dayMap = [];
        foreach ($rawDailyRows as $row) {
            $dayKey = (string) ($row['booking_day'] ?? '');
            if ($dayKey !== '') {
                $dayMap[$dayKey] = (int) ($row['total'] ?? 0);
            }
        }

        $bookingsPerDay = [];
        for ($i = 0; $i < 14; $i++) {
            $dayStr = $startDate->modify("+{$i} days")->format('Y-m-d');
            $bookingsPerDay[] = [
                'date' => $dayStr,
                'count' => $dayMap[$dayStr] ?? 0,
            ];
        }

        return [
            'total_students' => $totalStudents,
            'total_tutors' => $totalTutors,
            'pending_verifications' => $pendingVerifications,
            'verified_tutors' => $verifiedTutors,
            'active_bookings' => $activeBookings,
            'completed_bookings' => $completedBookings,
            'total_revenue' => $totalRevenue,
            'bookings_per_day' => $bookingsPerDay,
            'bookings_by_status' => $bookingsByStatus,
        ];
    }
}
