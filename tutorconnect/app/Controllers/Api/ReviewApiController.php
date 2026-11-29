<?php
/**
 * Api\ReviewApiController: JSON endpoint for submitting student reviews on completed bookings.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Booking;
use App\Models\Review;
use PDOException;

class ReviewApiController extends Controller
{
    public function create(): void
    {
        $this->requireCsrf(true, $this->jsonBody());
        $student = $this->requireRole(['student'], true);

        $rawBookingId = $this->input('booking_id');
        $bookingId = $this->parsePositiveInt($rawBookingId);
        if ($bookingId === null) {
            $this->json(false, 'Please provide a valid booking_id.', null, 422);
        }

        $rawRating = $this->input('rating');
        $rating = $this->parsePositiveInt($rawRating);
        if ($rating === null || $rating < 1 || $rating > 5) {
            $this->json(false, 'Rating must be an integer between 1 and 5.', null, 422);
        }

        $rawComment = $this->input('comment', '');
        if (!is_string($rawComment) && $rawComment !== null) {
            $this->json(false, 'Comment must be a string.', null, 422);
        }
        $comment = trim((string) ($rawComment ?? ''));
        if (mb_strlen($comment) > 500) {
            $this->json(false, 'Comment must be 500 characters or fewer.', null, 422);
        }
        $commentToSave = $comment !== '' ? $comment : null;

        try {
            $booking = (new Booking())->findById($bookingId);
            if (!$booking) {
                $this->json(false, 'Booking not found.', null, 404);
            }

            if ((int) $booking['student_id'] !== (int) $student['id']) {
                $this->json(false, 'You are not authorized to review this booking.', null, 403);
            }

            if ((string) $booking['status'] !== 'completed') {
                $this->json(false, 'Only completed bookings can be reviewed.', null, 409);
            }

            $reviewModel = new Review();
            if ($reviewModel->existsForBooking($bookingId)) {
                $this->json(false, 'You have already reviewed this booking.', null, 409);
            }

            $tutorId = (int) $booking['tutor_id'];
            $reviewId = $reviewModel->create($bookingId, (int) $student['id'], $tutorId, $rating, $commentToSave);
            $reviewModel->recalculateTutorRating($tutorId);

            $this->json(true, 'Thank you for your review!', [
                'review' => [
                    'id' => $reviewId,
                    'booking_id' => $bookingId,
                    'tutor_id' => $tutorId,
                    'rating' => $rating,
                    'comment' => $commentToSave,
                ],
            ], 201);
        } catch (PDOException $e) {
            if ($this->isUniqueViolation($e)) {
                $this->json(false, 'You have already reviewed this booking.', null, 409);
            }
            log_error('ReviewApiController::create PDOException', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('ReviewApiController::create failed', $e);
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

    private function isUniqueViolation(PDOException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        if ($sqlState === '23000') {
            return true;
        }
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'unique') || str_contains($msg, 'duplicate');
    }
}
