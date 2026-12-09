<?php
/**
 * Availability model for weekly recurring tutor time windows.
 */

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class Availability
{
    public const SCHEDULE_TIMEZONE = 'Asia/Dhaka';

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

    public function findByIdForTutor(int $id, int $tutorId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, tutor_id, day_of_week, start_time, end_time, is_active
             FROM tutor_availability
             WHERE id = ? AND tutor_id = ?
             LIMIT 1'
        );
        $stmt->execute([$id, $tutorId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function delete(int $id, int $tutorId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM tutor_availability WHERE id = ? AND tutor_id = ?');
        $stmt->execute([$id, $tutorId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Return free start times (HH:MM in GMT+6 / Asia/Dhaka) for a tutor on a given date,
     * derived from active weekly recurring windows and excluding any time range that
     * overlaps booked/blocked availability_slots or pending/confirmed bookings
     * (covering both single/trial sessions and subscription sessions).
     *
     * @param int    $tutorId        Tutor user ID
     * @param string $date           Target date in YYYY-MM-DD (GMT+6)
     * @param int    $sessionMinutes Session duration in minutes (e.g. 30, 45, 60, 90)
     * @return string[]              Sorted list of free start times in HH:MM (GMT+6)
     */
    public function openStartTimes(int $tutorId, string $date, int $sessionMinutes = 60): array
    {
        if ($tutorId <= 0 || $sessionMinutes < 15 || $sessionMinutes > 240) {
            return [];
        }

        $tzLocal = new DateTimeZone(self::SCHEDULE_TIMEZONE);
        $tzUtc = new DateTimeZone('UTC');

        $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tzLocal);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
            return [];
        }

        $dayOfWeek = (int) $dateObj->format('N'); // 1=Mon .. 7=Sun
        $windows = $this->getForTutorOnDay($tutorId, $dayOfWeek);
        if (empty($windows)) {
            return [];
        }

        // Convert the GMT+6 day boundaries into UTC for querying availability_slots / bookings
        $dayStartUtc = $dateObj->setTimezone($tzUtc)->format('Y-m-d H:i:s');
        $dayEndUtc = $dateObj->modify('+1 day')->setTimezone($tzUtc)->format('Y-m-d H:i:s');

        // Collect all busy UTC intervals: booked/blocked slots + any pending/confirmed bookings
        // (both single/trial bookings and subscription bookings reference availability_slots).
        $stmt = $this->db->prepare(
            "SELECT s.start_time, s.end_time
             FROM availability_slots s
             WHERE s.tutor_id = ?
               AND s.status IN ('booked', 'blocked')
               AND s.start_time < ?
               AND s.end_time > ?
             UNION
             SELECT s.start_time, s.end_time
             FROM bookings b
             INNER JOIN availability_slots s ON s.id = b.slot_id
             WHERE b.tutor_id = ?
               AND b.status IN ('pending', 'confirmed')
               AND s.start_time < ?
               AND s.end_time > ?"
        );
        $stmt->execute([
            $tutorId,
            $dayEndUtc,
            $dayStartUtc,
            $tutorId,
            $dayEndUtc,
            $dayStartUtc,
        ]);

        $busyIntervals = [];
        foreach ($stmt->fetchAll() as $row) {
            $bStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['start_time'], $tzUtc);
            $bEnd = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['end_time'], $tzUtc);
            if ($bStart && $bEnd && $bEnd > $bStart) {
                $busyIntervals[] = [$bStart->getTimestamp(), $bEnd->getTimestamp()];
            }
        }

        $nowTs = time();
        $durationSec = $sessionMinutes * 60;
        $stepSec = (($sessionMinutes % 30) === 0 ? 30 : 15) * 60;
        $freeSet = [];

        foreach ($windows as $win) {
            $winStartStr = substr((string) ($win['start_time'] ?? ''), 0, 5);
            $winEndStr = substr((string) ($win['end_time'] ?? ''), 0, 5);

            $winStart = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $winStartStr, $tzLocal);
            $winEnd = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $winEndStr, $tzLocal);
            if (!$winStart || !$winEnd || $winEnd <= $winStart) {
                continue;
            }

            $winStartTs = $winStart->getTimestamp();
            $winEndTs = $winEnd->getTimestamp();

            for ($cursorTs = $winStartTs; ($cursorTs + $durationSec) <= $winEndTs; $cursorTs += $stepSec) {
                if ($cursorTs <= $nowTs) {
                    continue;
                }

                $candEndTs = $cursorTs + $durationSec;
                $conflicts = false;
                foreach ($busyIntervals as [$busyStart, $busyEnd]) {
                    if ($busyStart < $candEndTs && $busyEnd > $cursorTs) {
                        $conflicts = true;
                        break;
                    }
                }

                if (!$conflicts) {
                    $label = (new DateTimeImmutable('@' . $cursorTs))
                        ->setTimezone($tzLocal)
                        ->format('H:i');
                    $freeSet[$label] = true;
                }
            }
        }

        $freeTimes = array_keys($freeSet);
        sort($freeTimes);
        return $freeTimes;
    }

    /**
     * Return all candidate start times (HH:MM in GMT+6) for each ISO weekday (1..7)
     * based purely on the tutor's active weekly recurring windows and a session length.
     * Used to populate weekday time selectors before exact-date conflict checks run.
     *
     * @return array<int, string[]> Map of ISO weekday (1..7) => sorted HH:MM start times
     */
    public function candidateStartTimesByWeekday(int $tutorId, int $sessionMinutes = 60): array
    {
        $byDay = [];
        for ($d = 1; $d <= 7; $d++) {
            $byDay[$d] = [];
        }
        if ($tutorId <= 0 || $sessionMinutes < 15 || $sessionMinutes > 240) {
            return $byDay;
        }

        $tzLocal = new DateTimeZone(self::SCHEDULE_TIMEZONE);
        $durationSec = $sessionMinutes * 60;
        $stepSec = (($sessionMinutes % 30) === 0 ? 30 : 15) * 60;
        $refDate = '2026-01-05'; // arbitrary reference date for HH:MM arithmetic

        foreach ($this->getForTutor($tutorId, true) as $win) {
            $dow = (int) ($win['day_of_week'] ?? 0);
            if ($dow < 1 || $dow > 7) {
                continue;
            }
            $winStartStr = substr((string) ($win['start_time'] ?? ''), 0, 5);
            $winEndStr = substr((string) ($win['end_time'] ?? ''), 0, 5);
            $winStart = DateTimeImmutable::createFromFormat('Y-m-d H:i', $refDate . ' ' . $winStartStr, $tzLocal);
            $winEnd = DateTimeImmutable::createFromFormat('Y-m-d H:i', $refDate . ' ' . $winEndStr, $tzLocal);
            if (!$winStart || !$winEnd || $winEnd <= $winStart) {
                continue;
            }

            for ($ts = $winStart->getTimestamp(); ($ts + $durationSec) <= $winEnd->getTimestamp(); $ts += $stepSec) {
                $label = (new DateTimeImmutable('@' . $ts))->setTimezone($tzLocal)->format('H:i');
                $byDay[$dow][$label] = true;
            }
        }

        foreach ($byDay as $d => $set) {
            $list = array_keys($set);
            sort($list);
            $byDay[$d] = $list;
        }
        return $byDay;
    }
}
