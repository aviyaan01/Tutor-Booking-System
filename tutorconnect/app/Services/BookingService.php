<?php
/**
 * BookingService: atomic, conflict-proof booking creation and state transitions.
 */

namespace App\Services;

use App\Core\Database;
use App\Exceptions\InvalidTransitionException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

class BookingService
{
    private PDO $db;
    private Notifier $notifier;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->notifier = new Notifier($this->db);
    }

    /**
     * Atomically book an open future availability slot for a student.
     *
     * @throws SlotUnavailableException
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function book(int $studentId, int $slotId, ?string $nowStr = null): array
    {
        $now = $nowStr ?? date('Y-m-d H:i:s');
        $nowTs = strtotime($now);
        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';

        try {
            $this->db->beginTransaction();

            $slotStmt = $this->db->prepare(
                "SELECT s.id, s.tutor_id, s.start_time, s.end_time, s.status,
                        tp.hourly_rate, tp.verified,
                        u.status AS tutor_status, u.role AS tutor_role
                 FROM availability_slots s
                 INNER JOIN tutor_profiles tp ON tp.user_id = s.tutor_id
                 INNER JOIN users u ON u.id = s.tutor_id
                 WHERE s.id = ?
                 LIMIT 1{$forUpdate}"
            );
            $slotStmt->execute([$slotId]);
            $slot = $slotStmt->fetch();

            if (!$slot) {
                throw new SlotUnavailableException('Selected time slot was not found.', 404);
            }

            if (($slot['status'] ?? '') !== 'open') {
                throw new SlotUnavailableException('This time slot is no longer available.');
            }

            $startTs = strtotime((string) $slot['start_time']);
            $endTs = strtotime((string) $slot['end_time']);
            if ($startTs === false || $endTs === false || $endTs <= $startTs) {
                throw new SlotUnavailableException('Selected slot has an invalid time range.', 422);
            }

            if ($startTs <= $nowTs) {
                throw new InvalidArgumentException('You can only book slots in the future.', 422);
            }

            $tutorId = (int) $slot['tutor_id'];
            if ($studentId === $tutorId) {
                throw new InvalidArgumentException('You cannot book your own tutoring slot.', 422);
            }

            if (
                (int) ($slot['verified'] ?? 0) !== 1
                || ($slot['tutor_status'] ?? '') !== 'active'
                || ($slot['tutor_role'] ?? '') !== 'tutor'
            ) {
                throw new RuntimeException('This tutor is not currently available for booking.', 422);
            }

            $durationHours = ($endTs - $startTs) / 3600.0;
            $price = round(((float) $slot['hourly_rate']) * $durationHours, 2);

            try {
                $insStmt = $this->db->prepare(
                    'INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, active_slot_id)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $insStmt->execute([$studentId, $tutorId, $slotId, 'pending', $price, $slotId]);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new SlotUnavailableException(
                        'This slot has just been booked by someone else.',
                        409,
                        $e
                    );
                }
                throw $e;
            }

            $bookingId = (int) $this->db()->lastInsertId();

            $updStmt = $this->db->prepare(
                'UPDATE availability_slots
                 SET status = ?
                 WHERE id = ? AND status = ?'
            );
            $updStmt->execute(['booked', $slotId, 'open']);
            if ($updStmt->rowCount() === 0) {
                throw new SlotUnavailableException('This time slot is no longer available.');
            }

            $this->db->commit();

            $created = (new Booking($this->db))->findById($bookingId) ?? [
                'id' => $bookingId,
                'student_id' => $studentId,
                'tutor_id' => $tutorId,
                'slot_id' => $slotId,
                'status' => 'pending',
                'price' => $price,
                'active_slot_id' => $slotId,
            ];

            $this->safeNotify(fn() => $this->notifier->bookingRequested($created));

            return $created;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel a pending or confirmed booking (student > 12h before start, or tutor anytime) and reopen the slot.
     *
     * @throws InvalidTransitionException
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function cancel(int $bookingId, int $actorUserId, ?string $nowStr = null): array
    {
        $nowTs = strtotime($nowStr ?? date('Y-m-d H:i:s'));

        $cancelled = $this->applyTransition(
            $bookingId,
            'cancelled',
            static function (array $booking) use ($actorUserId, $nowTs): void {
                $isStudent = $actorUserId === (int) $booking['student_id'];
                $isTutor = $actorUserId === (int) $booking['tutor_id'];
                if (!$isStudent && !$isTutor) {
                    throw new RuntimeException('You are not authorized to cancel this booking.', 403);
                }

                if ($isStudent && Booking::canTransition((string) $booking['status'], 'cancelled')) {
                    $startTs = strtotime((string) $booking['start_time']);
                    if ($startTs === false || ($startTs - $nowTs) <= 12 * 3600) {
                        throw new InvalidArgumentException(
                            'Students can only cancel a booking more than 12 hours before the session start time.',
                            422
                        );
                    }
                }
            },
            true
        );

        $this->safeNotify(fn() => $this->notifier->bookingCancelled($cancelled, $actorUserId));

        return $cancelled;
    }

    /**
     * Confirm a pending booking (tutor only).
     * Generates and persists a Jitsi meeting_link inside the same transaction
     * when the tutor's teaching mode is online or both.
     *
     * @throws InvalidTransitionException
     * @throws RuntimeException
     */
    public function confirm(int $bookingId, int $tutorId): array
    {
        $bookingModel = new Booking($this->db);

        try {
            $this->db->beginTransaction();

            $booking = $bookingModel->findById($bookingId);
            if (!$booking) {
                throw new RuntimeException("Booking #{$bookingId} not found.", 404);
            }

            if ($tutorId !== (int) $booking['tutor_id']) {
                throw new RuntimeException('You are not authorized to confirm this booking.', 403);
            }

            $updated = $bookingModel->transition($bookingId, 'confirmed');

            $modeStmt = $this->db->prepare('SELECT mode FROM tutor_profiles WHERE user_id = ? LIMIT 1');
            $modeStmt->execute([$tutorId]);
            $mode = (string) ($modeStmt->fetchColumn() ?: '');

            if (in_array($mode, ['online', 'both'], true)) {
                $meetingLink = 'https://meet.jit.si/TutorConnect-' . bin2hex(random_bytes(6));
                $linkStmt = $this->db->prepare('UPDATE bookings SET meeting_link = ? WHERE id = ?');
                $linkStmt->execute([$meetingLink, $bookingId]);
            }

            $this->db->commit();

            $confirmed = $bookingModel->findById($bookingId) ?? $updated;
            $this->safeNotify(fn() => $this->notifier->bookingConfirmed($confirmed));

            return $confirmed;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reject a pending booking (tutor only) and reopen the slot.
     *
     * @throws InvalidTransitionException
     * @throws RuntimeException
     */
    public function reject(int $bookingId, int $tutorId): array
    {
        $rejected = $this->applyTransition(
            $bookingId,
            'rejected',
            static function (array $booking) use ($tutorId): void {
                if ($tutorId !== (int) $booking['tutor_id']) {
                    throw new RuntimeException('You are not authorized to reject this booking.', 403);
                }
            },
            true
        );

        $this->safeNotify(fn() => $this->notifier->bookingRejected($rejected));

        return $rejected;
    }

    /**
     * Mark a confirmed booking as completed (tutor only, after start_time has passed).
     *
     * @throws InvalidTransitionException
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function complete(int $bookingId, int $tutorId, ?string $nowStr = null): array
    {
        $nowTs = strtotime($nowStr ?? date('Y-m-d H:i:s'));

        $completed = $this->applyTransition(
            $bookingId,
            'completed',
            static function (array $booking) use ($tutorId, $nowTs): void {
                if ($tutorId !== (int) $booking['tutor_id']) {
                    throw new RuntimeException('You are not authorized to complete this booking.', 403);
                }

                if (Booking::canTransition((string) $booking['status'], 'completed')) {
                    $startTs = strtotime((string) $booking['start_time']);
                    if ($startTs === false || $startTs > $nowTs) {
                        throw new InvalidArgumentException(
                            'You can only mark a booking as completed after its start time has passed.',
                            422
                        );
                    }
                }
            },
            false
        );

        $this->safeNotify(fn() => $this->notifier->bookingCompleted($completed));

        return $completed;
    }

    private function applyTransition(
        int $bookingId,
        string $newStatus,
        callable $authorize,
        bool $reopenSlot
    ): array {
        $bookingModel = new Booking($this->db);

        try {
            $this->db->beginTransaction();

            $booking = $bookingModel->findById($bookingId);
            if (!$booking) {
                throw new RuntimeException("Booking #{$bookingId} not found.", 404);
            }

            $authorize($booking);

            $updated = $bookingModel->transition($bookingId, $newStatus);

            if ($reopenSlot) {
                $slotStmt = $this->db->prepare(
                    'UPDATE availability_slots
                     SET status = ?
                     WHERE id = ? AND status = ?'
                );
                $slotStmt->execute(['open', (int) $booking['slot_id'], 'booked']);
            }

            $this->db->commit();

            return $bookingModel->findById($bookingId) ?? $updated;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function safeNotify(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            if (function_exists('log_error')) {
                log_error('BookingService notification dispatch failed', $e);
            }
        }
    }

    private function db(): PDO
    {
        return $this->db;
    }
}
