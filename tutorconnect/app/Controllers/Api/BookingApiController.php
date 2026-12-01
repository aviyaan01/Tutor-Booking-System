<?php
/**
 * Api\BookingApiController: JSON endpoints for creating and transitioning bookings.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Database;
use App\Exceptions\InvalidTransitionException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\Notifier;
use InvalidArgumentException;
use RuntimeException;

class BookingApiController extends Controller
{
    private const ALLOWED_HISTORY_STATUSES = ['pending', 'confirmed', 'completed', 'rejected', 'cancelled'];

    public function history(): void
    {
        $user = $this->requireRole(['student', 'tutor'], true);

        $rawStatus = strtolower(trim((string) ($_GET['status'] ?? '')));
        if ($rawStatus !== '' && !in_array($rawStatus, self::ALLOWED_HISTORY_STATUSES, true)) {
            $this->json(
                false,
                'Invalid status filter. Allowed values: ' . implode(', ', self::ALLOWED_HISTORY_STATUSES) . '.',
                null,
                422
            );
        }

        $rawPage = $_GET['page'] ?? '1';
        $page = is_numeric($rawPage) ? max(1, (int) $rawPage) : 1;
        $statusFilter = $rawStatus !== '' ? $rawStatus : null;

        try {
            $bookingModel = new Booking();
            $result = $user['role'] === 'tutor'
                ? $bookingModel->forTutor((int) $user['id'], $statusFilter, $page, 10)
                : $bookingModel->forStudent((int) $user['id'], $statusFilter, $page, 10);

            $this->json(true, 'Booking history loaded.', [
                'role' => $user['role'],
                'status' => $rawStatus,
                'items' => $result['items'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'total_pages' => $result['total_pages'],
            ], 200);
        } catch (\Throwable $e) {
            log_error('BookingApiController::history failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function create(): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $student = $this->requireRole(['student'], true);

        $rawSlotId = $this->input('slot_id');
        $slotId = $this->parsePositiveInt($rawSlotId);
        if ($slotId === null) {
            $this->json(false, 'Please provide a valid slot_id.', null, 422);
        }

        $sessionMode = strtolower(trim((string) ($this->input('session_mode') ?? '')));
        $venueType = null;
        $locationId = null;

        if ($sessionMode !== 'online') {
            $rawVenue = trim((string) ($this->input('venue_type') ?? ''));
            $rawLoc = $this->input('location_id');
            if ($rawVenue !== '') {
                $venueType = $rawVenue;
            }
            if ($rawLoc !== null && $rawLoc !== '') {
                $locationId = $this->parsePositiveInt($rawLoc);
                if ($locationId === null) {
                    $this->json(false, 'Please select a valid teaching area.', null, 422);
                }
            }
        }

        $this->executeAction(function () use ($student, $slotId, $venueType, $locationId): void {
            $booking = (new BookingService())->book((int) $student['id'], $slotId, null, $venueType, $locationId);
            $this->json(true, 'Booking request sent successfully.', ['booking' => $booking], 201);
        }, 'BookingApiController::create');
    }

    public function confirm(string $id): void
    {
        $this->handleTutorTransition($id, 'confirm', 'Booking confirmed.');
    }

    /**
     * POST /api/bookings/{id}/report — report an issue/safety concern on a booking (student or tutor of that booking).
     */
    public function report(string $id): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $user = $this->requireRole(['student', 'tutor'], true);

        $bookingId = $this->parsePositiveInt($id);
        if ($bookingId === null) {
            $this->json(false, 'Invalid booking ID.', null, 422);
        }

        $reason = trim((string) ($body['reason'] ?? ($_POST['reason'] ?? '')));
        $details = trim((string) ($body['details'] ?? ($_POST['details'] ?? '')));

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 100) {
            $this->json(false, 'Please choose or enter a report reason (3 to 100 characters).', null, 422);
        }
        if (mb_strlen($details) > 1000) {
            $this->json(false, 'Report details must not exceed 1000 characters.', null, 422);
        }

        try {
            $pdo = Database::getConnection();
            $booking = (new Booking($pdo))->findById($bookingId);
            if (!$booking) {
                $this->json(false, 'Booking not found.', null, 404);
            }

            $reporterId = (int) $user['id'];
            $studentId = (int) $booking['student_id'];
            $tutorId = (int) $booking['tutor_id'];
            if ($reporterId !== $studentId && $reporterId !== $tutorId) {
                $this->json(false, 'You are not authorized to report this booking.', null, 403);
            }

            $targetUserId = $reporterId === $studentId ? $tutorId : $studentId;

            $stmt = $pdo->prepare(
                'INSERT INTO reports (reporter_id, booking_id, target_user_id, reason, details, status)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $reporterId,
                $bookingId,
                $targetUserId,
                $reason,
                $details !== '' ? $details : null,
                'open',
            ]);
            $reportId = (int) $pdo->lastInsertId();

            (new Notifier($pdo))->notifyAdmins(
                "New safety report #{$reportId} filed on booking #{$bookingId} ({$reason})."
            );

            $this->json(true, 'Report submitted. Our administrators have been notified.', [
                'report_id' => $reportId,
                'booking_id' => $bookingId,
            ], 201);
        } catch (\Throwable $e) {
            log_error('BookingApiController::report failed', $e);
            $this->json(false, 'Could not submit report. Please try again.', null, 500);
        }
    }

    public function reject(string $id): void
    {
        $this->handleTutorTransition($id, 'reject', 'Booking rejected and slot reopened.');
    }

    public function complete(string $id): void
    {
        $this->handleTutorTransition($id, 'complete', 'Booking marked as completed.');
    }

    public function cancel(string $id): void
    {
        $this->requireCsrf(true, $this->jsonBody());
        $user = $this->requireRole(['student', 'tutor'], true);

        $bookingId = $this->parsePositiveInt($id);
        if ($bookingId === null) {
            $this->json(false, 'Invalid booking ID.', null, 422);
        }

        $this->executeAction(function () use ($bookingId, $user): void {
            $booking = (new BookingService())->cancel($bookingId, (int) $user['id']);
            $this->json(true, 'Booking cancelled and slot reopened.', ['booking' => $booking], 200);
        }, 'BookingApiController::cancel');
    }

    private function handleTutorTransition(string $id, string $method, string $successMessage): void
    {
        $this->requireCsrf(true, $this->jsonBody());
        $tutor = $this->requireRole(['tutor'], true);

        $bookingId = $this->parsePositiveInt($id);
        if ($bookingId === null) {
            $this->json(false, 'Invalid booking ID.', null, 422);
        }

        $this->executeAction(function () use ($bookingId, $tutor, $method, $successMessage): void {
            $service = new BookingService();
            $meetingPlace = $method === 'confirm' ? (string) ($this->input('meeting_place') ?? '') : null;
            $booking = match ($method) {
                'confirm' => $service->confirm($bookingId, (int) $tutor['id'], $meetingPlace),
                'reject' => $service->reject($bookingId, (int) $tutor['id']),
                'complete' => $service->complete($bookingId, (int) $tutor['id']),
                default => throw new RuntimeException('Unsupported booking action.', 422),
            };
            $this->json(true, $successMessage, ['booking' => $booking], 200);
        }, "BookingApiController::{$method}");
    }

    private function executeAction(callable $callback, string $context): void
    {
        try {
            $callback();
        } catch (SlotUnavailableException $e) {
            $status = $e->getCode() === 404 ? 404 : 409;
            $this->json(false, $e->getMessage(), null, $status);
        } catch (InvalidTransitionException $e) {
            $this->json(false, $e->getMessage(), null, 409);
        } catch (InvalidArgumentException $e) {
            $this->json(false, $e->getMessage(), null, 422);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = in_array($code, [403, 404, 409, 422], true) ? $code : 422;
            $this->json(false, $e->getMessage(), null, $status);
        } catch (\Throwable $e) {
            log_error($context . ' failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit(trim($value))) {
            $intVal = (int) trim($value);
            return $intVal > 0 ? $intVal : null;
        }
        return null;
    }
}
