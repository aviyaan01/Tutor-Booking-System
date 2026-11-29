<?php
/**
 * Api\BookingApiController: JSON endpoints for creating and transitioning bookings.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Exceptions\InvalidTransitionException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Services\BookingService;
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
        $this->requireCsrf(true, $this->jsonBody());
        $student = $this->requireRole(['student'], true);

        $rawSlotId = $this->input('slot_id');
        $slotId = $this->parsePositiveInt($rawSlotId);
        if ($slotId === null) {
            $this->json(false, 'Please provide a valid slot_id.', null, 422);
        }

        $this->executeAction(function () use ($student, $slotId): void {
            $booking = (new BookingService())->book((int) $student['id'], $slotId);
            $this->json(true, 'Booking request sent successfully.', ['booking' => $booking], 201);
        }, 'BookingApiController::create');
    }

    public function confirm(string $id): void
    {
        $this->handleTutorTransition($id, 'confirm', 'Booking confirmed.');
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
            $booking = match ($method) {
                'confirm' => $service->confirm($bookingId, (int) $tutor['id']),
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
