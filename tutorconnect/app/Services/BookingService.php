<?php
/**
 * BookingService: computes real availability and performs conflict-proof booking
 * using a DB transaction, SELECT ... FOR UPDATE, and a DB unique constraint.
 */

namespace App\Services;

use App\Models\Availability;
use App\Models\Booking;
use DateTimeImmutable;
use PDO;
use PDOException;

class BookingService
{
    private PDO $db;
    private int $slotMinutes;

    public function __construct(?PDO $db = null, int $slotMinutes = 60)
    {
        $this->db = $db ?? Database::getConnection();
        $this->slotMinutes = $slotMinutes;
    }

    /**
     * Compute real 1-hour slots for a tutor on a specific Y-m-d date.
     */
    public function getAvailableSlots(int $tutorId, string $date): array
    {
        $targetDate = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$targetDate || $targetDate->format('Y-m-d') !== $date) {
            return [];
        }

        $today = new DateTimeImmutable('today');
        if ($targetDate < $today) {
            return [];
        }

        $dayOfWeek = (int) $targetDate->format('N'); // 1 (Mon) .. 7 (Sun)
        $availabilityModel = new Availability($this->db);
        $windows = $availabilityModel->getForTutorOnDay($tutorId, $dayOfWeek);

        if (empty($windows)) {
            return [];
        }

        $bookingModel = new Booking($this->db);
        $occupied = $bookingModel->getOccupiedSlotsForDate($tutorId, $date);

        $now = new DateTimeImmutable('now');
        $slots = [];

        foreach ($windows as $window) {
            $cursor = new DateTimeImmutable($date . ' ' . $window['start_time']);
            $windowEnd = new DateTimeImmutable($date . ' ' . $window['end_time']);

            while ($cursor < $windowEnd) {
                $slotEnd = $cursor->modify('+' . $this->slotMinutes . ' minutes');
                if ($slotEnd > $windowEnd) {
                    break;
                }

                $startStr = $cursor->format('H:i:s');
                $endStr = $slotEnd->format('H:i:s');

                // Skip slots that have already started today.
                if ($cursor <= $now) {
                    $cursor = $slotEnd;
                    continue;
                }

                $isOccupied = false;
                foreach ($occupied as $booked) {
                    if ($booked['start_time'] < $endStr && $booked['end_time'] > $startStr) {
                        $isOccupied = true;
                        break;
                    }
                }

                $slots[] = [
                    'start_time' => $cursor->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                    'label' => $cursor->format('g:i A') . ' - ' . $slotEnd->format('g:i A'),
                    'available' => !$isOccupied,
                ];

                $cursor = $slotEnd;
            }
        }

        return $slots;
    }

    /**
     * Create a booking inside an atomic transaction.
     *
     * Returns ['ok' => bool, 'status' => int, 'message' => string, 'data' => ?array].
     */
    public function createBooking(
        int $studentId,
        int $tutorId,
        int $subjectId,
        string $date,
        string $startTime,
        string $mode,
        ?string $notes = null
    ): array {
        $slotStart = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $startTime);
        if (!$slotStart) {
            return ['ok' => false, 'status' => 422, 'message' => 'Invalid booking date or start time.', 'data' => null];
        }

        if ($slotStart <= new DateTimeImmutable('now')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Booking slot must be in the future.', 'data' => null];
        }

        if ($studentId === $tutorId) {
            return ['ok' => false, 'status' => 422, 'message' => 'You cannot book a session with yourself.', 'data' => null];
        }

        $slotEnd = $slotStart->modify('+' . $this->slotMinutes . ' minutes');
        // Prevent slots crossing midnight into another day.
        if ($slotEnd->format('Y-m-d') !== $date && $slotEnd->format('H:i:s') !== '00:00:00') {
            return ['ok' => false, 'status' => 422, 'message' => 'Invalid slot time range.', 'data' => null];
        }

        $startSql = $slotStart->format('H:i:s');
        $endSql = $slotEnd->format('H:i:s');
        $dayOfWeek = (int) $slotStart->format('N');

        try {
            $this->db->beginTransaction();

            // 1. Lock the tutor's profile row to serialize concurrent booking requests for this tutor.
            $tutorStmt = $this->db->prepare(
                'SELECT tp.user_id, tp.hourly_rate, tp.teaching_mode, tp.is_verified, u.is_active
                 FROM tutor_profiles tp
                 INNER JOIN users u ON u.id = tp.user_id
                 WHERE tp.user_id = ? AND u.role = "tutor"
                 FOR UPDATE'
            );
            $tutorStmt->execute([$tutorId]);
            $tutor = $tutorStmt->fetch();

            if (!$tutor || (int) $tutor['is_active'] !== 1 || (int) $tutor['is_verified'] !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Tutor is unavailable or not verified.', 'data' => null];
            }

            // Verify teaching mode compatibility.
            if ($tutor['teaching_mode'] !== 'both' && $tutor['teaching_mode'] !== $mode) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => 'Selected mode is not offered by this tutor.', 'data' => null];
            }

            // 2. Verify tutor teaches this active subject.
            $subjStmt = $this->db->prepare(
                'SELECT s.id
                 FROM subjects s
                 INNER JOIN tutor_subjects ts ON ts.subject_id = s.id
                 WHERE ts.tutor_id = ? AND s.id = ? AND s.is_active = 1
                 LIMIT 1'
            );
            $subjStmt->execute([$tutorId, $subjectId]);
            if (!$subjStmt->fetch()) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => 'This tutor does not teach the selected subject.', 'data' => null];
            }

            // 3. Verify the requested slot falls inside an active weekly availability window
            // and aligns to the configured slot duration (e.g. 60-minute steps).
            $availStmt = $this->db->prepare(
                'SELECT start_time, end_time
                 FROM tutor_availability
                 WHERE tutor_id = ? AND day_of_week = ? AND is_active = 1
                   AND start_time <= ? AND end_time >= ?
                 FOR UPDATE'
            );
            $availStmt->execute([$tutorId, $dayOfWeek, $startSql, $endSql]);
            $window = $availStmt->fetch();

            if (!$window) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => 'The tutor is not available during this time slot.', 'data' => null];
            }

            $windowStart = new DateTimeImmutable($date . ' ' . $window['start_time']);
            $diffMinutes = (int) (($slotStart->getTimestamp() - $windowStart->getTimestamp()) / 60);
            if ($diffMinutes < 0 || ($diffMinutes % $this->slotMinutes) !== 0) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => 'Please choose one of the listed available slots.', 'data' => null];
            }

            // 4. Lock any overlapping active tutor bookings with SELECT ... FOR UPDATE.
            $conflictStmt = $this->db->prepare(
                'SELECT id
                 FROM bookings
                 WHERE tutor_id = ? AND booking_date = ?
                   AND status IN ("pending", "accepted", "completed")
                   AND start_time < ? AND end_time > ?
                 FOR UPDATE'
            );
            $conflictStmt->execute([$tutorId, $date, $endSql, $startSql]);
            if ($conflictStmt->fetch()) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'This time slot has already been booked. Please select another slot.', 'data' => null];
            }

            // 5. Prevent student from double-booking themselves at the same time.
            $studentConflictStmt = $this->db->prepare(
                'SELECT id
                 FROM bookings
                 WHERE student_id = ? AND booking_date = ?
                   AND status IN ("pending", "accepted", "completed")
                   AND start_time < ? AND end_time > ?
                 FOR UPDATE'
            );
            $studentConflictStmt->execute([$studentId, $date, $endSql, $startSql]);
            if ($studentConflictStmt->fetch()) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 409, 'message' => 'You already have another booking at this date and time.', 'data' => null];
            }

            // 6. Insert booking with active_lock = 1 (protected by UNIQUE KEY uniq_tutor_slot_active).
            $insertStmt = $this->db->prepare(
                'INSERT INTO bookings
                 (student_id, tutor_id, subject_id, booking_date, start_time, end_time, mode, hourly_rate, notes, status, active_lock)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pending", 1)'
            );
            $insertStmt->execute([
                $studentId,
                $tutorId,
                $subjectId,
                $date,
                $startSql,
                $endSql,
                $mode,
                (float) $tutor['hourly_rate'],
                $notes !== null ? trim($notes) : null,
            ]);

            $bookingId = (int) $this->db->lastInsertId();
            $this->db->commit();

            return [
                'ok' => true,
                'status' => 201,
                'message' => 'Booking request submitted successfully.',
                'data' => [
                    'booking_id' => $bookingId,
                    'booking_date' => $date,
                    'start_time' => $slotStart->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                    'status' => 'pending',
                ],
            ];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // SQLSTATE 23000 = Integrity constraint violation (catches uniq_tutor_slot_active under race conditions).
            if ((string) $e->getCode() === '23000') {
                return ['ok' => false, 'status' => 409, 'message' => 'This time slot has already been booked. Please select another slot.', 'data' => null];
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tutor updates booking status (accept, reject, or mark completed).
     */
    public function updateStatusByTutor(int $bookingId, int $tutorId, string $newStatus): array
    {
        if (!in_array($newStatus, ['accepted', 'rejected', 'completed'], true)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Invalid booking status.', 'data' => null];
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT id, status FROM bookings WHERE id = ? AND tutor_id = ? FOR UPDATE'
            );
            $stmt->execute([$bookingId, $tutorId]);
            $booking = $stmt->fetch();

            if (!$booking) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Booking not found.', 'data' => null];
            }

            $current = $booking['status'];
            $allowedNext = match ($current) {
                'pending' => ['accepted', 'rejected'],
                'accepted' => ['completed'],
                default => [],
            };

            if (!in_array($newStatus, $allowedNext, true)) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => "Cannot change status from {$current} to {$newStatus}.", 'data' => null];
            }

            // Release the active_lock if rejected so another student can book the slot.
            $activeLock = ($newStatus === 'rejected') ? null : 1;

            $upd = $this->db->prepare('UPDATE bookings SET status = ?, active_lock = ? WHERE id = ?');
            $upd->execute([$newStatus, $activeLock, $bookingId]);

            $this->db->commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Booking ' . $newStatus . ' successfully.',
                'data' => ['booking_id' => $bookingId, 'status' => $newStatus],
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Student cancels an upcoming pending or accepted booking, freeing the slot lock.
     */
    public function cancelByStudent(int $bookingId, int $studentId): array
    {
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT id, status FROM bookings WHERE id = ? AND student_id = ? FOR UPDATE'
            );
            $stmt->execute([$bookingId, $studentId]);
            $booking = $stmt->fetch();

            if (!$booking) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Booking not found.', 'data' => null];
            }

            if (!in_array($booking['status'], ['pending', 'accepted'], true)) {
                $this->db->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => 'Only pending or accepted bookings can be cancelled.', 'data' => null];
            }

            $upd = $this->db->prepare('UPDATE bookings SET status = "cancelled", active_lock = NULL WHERE id = ?');
            $upd->execute([$bookingId]);

            $this->db->commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Booking cancelled successfully.',
                'data' => ['booking_id' => $bookingId, 'status' => 'cancelled'],
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
