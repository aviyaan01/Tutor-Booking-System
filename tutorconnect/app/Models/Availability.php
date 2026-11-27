<?php
/**
 * Availability model for weekly recurring tutor time windows.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class Availability
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function getForTutor(int $tutorId, bool $activeOnly = false): array
    {
        $sql = 'SELECT id, tutor_id, day_of_week, start_time, end_time, is_active
                FROM tutor_availability
                WHERE tutor_id = ?';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY day_of_week ASC, start_time ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$tutorId]);
        return $stmt->fetchAll();
    }

    public function getForTutorOnDay(int $tutorId, int $dayOfWeek): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, day_of_week, start_time, end_time
             FROM tutor_availability
             WHERE tutor_id = ? AND day_of_week = ? AND is_active = 1
             ORDER BY start_time ASC'
        );
        $stmt->execute([$tutorId, $dayOfWeek]);
        return $stmt->fetchAll();
    }

    public function hasOverlappingWindow(int $tutorId, int $dayOfWeek, string $startTime, string $endTime): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM tutor_availability
             WHERE tutor_id = ? AND day_of_week = ?
               AND start_time < ? AND end_time > ?'
        );
        $stmt->execute([$tutorId, $dayOfWeek, $endTime, $startTime]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(int $tutorId, int $dayOfWeek, string $startTime, string $endTime): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO tutor_availability (tutor_id, day_of_week, start_time, end_time, is_active)
             VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([$tutorId, $dayOfWeek, $startTime, $endTime]);
        return (int) $this->db->lastInsertId();
    }

    public function toggleActive(int $id, int $tutorId, bool $active): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tutor_availability SET is_active = ? WHERE id = ? AND tutor_id = ?'
        );
        $stmt->execute([$active ? 1 : 0, $id, $tutorId]);
        return $stmt->rowCount() > 0;
    }

    public function delete(int $id, int $tutorId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM tutor_availability WHERE id = ? AND tutor_id = ?');
        $stmt->execute([$id, $tutorId]);
        return $stmt->rowCount() > 0;
    }
}
