<?php
/**
 * BookingController: student booking view/creation/cancellation/reviews and tutor status actions.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Validator;
use App\Models\Booking;
use App\Models\Review;
use App\Services\BookingService;

class BookingController extends Controller
{
    public function studentIndex(): void
    {
        $student = $this->requireRole('student', false);

        try {
            $result = (new Booking())->forStudent((int) $student['id'], null, 1, 20);
            $this->render('bookings/student', [
                'pageTitle' => 'My Bookings',
                'bookings' => $result['items'],
            ]);
        } catch (\Throwable $e) {
            log_error('BookingController::studentIndex failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function apiCreate(): void
    {
        $student = $this->requireRole('student', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $validator = new Validator();
        $validator->required($body, [
            'tutor_id' => 'Tutor',
            'subject_id' => 'Subject',
            'booking_date' => 'Booking date',
            'start_time' => 'Time slot',
            'mode' => 'Session mode',
        ])
            ->intRange('tutor_id', $body['tutor_id'] ?? '', 1, 10000000, 'Tutor')
            ->intRange('subject_id', $body['subject_id'] ?? '', 1, 10000000, 'Subject')
            ->dateFormat('booking_date', $body['booking_date'] ?? '', 'Y-m-d', 'Booking date')
            ->timeFormat('start_time', $body['start_time'] ?? '', 'H:i', 'Time slot')
            ->inArray('mode', $body['mode'] ?? '', ['online', 'in_person'], 'Session mode')
            ->maxLength('notes', $body['notes'] ?? '', 500, 'Notes');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        try {
            $service = new BookingService(null, (int) app_config('slot_minutes', 60));
            $result = $service->createBooking(
                (int) $student['id'],
                (int) $body['tutor_id'],
                (int) $body['subject_id'],
                trim((string) $body['booking_date']),
                trim((string) $body['start_time']),
                trim((string) $body['mode']),
                isset($body['notes']) ? trim((string) $body['notes']) : null
            );

            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('BookingController::apiCreate failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiCancel(string $id): void
    {
        $student = $this->requireRole('student', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid booking ID.', null, 400);
        }

        try {
            $service = new BookingService();
            $result = $service->cancelByStudent((int) $id, (int) $student['id']);
            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('BookingController::apiCancel failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiTutorUpdateStatus(string $id): void
    {
        $tutor = $this->requireRole('tutor', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid booking ID.', null, 400);
        }

        $status = trim((string) ($body['status'] ?? ''));
        $validator = new Validator();
        $validator->required(['status' => $status], ['status' => 'Status'])
            ->inArray('status', $status, ['accepted', 'rejected', 'completed'], 'Status');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), null, 422);
        }

        try {
            $service = new BookingService();
            $result = $service->updateStatusByTutor((int) $id, (int) $tutor['id'], $status);
            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('BookingController::apiTutorUpdateStatus failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiReview(string $id): void
    {
        $student = $this->requireRole(['student'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid booking ID.', null, 422);
        }

        $validator = new Validator();
        $validator->required($body, ['rating' => 'Rating'])
            ->intRange('rating', $body['rating'] ?? '', 1, 5, 'Rating')
            ->maxLength('comment', $body['comment'] ?? '', 500, 'Comment');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        try {
            $bookingId = (int) $id;
            $booking = (new Booking())->findById($bookingId);
            if (!$booking) {
                $this->json(false, 'Booking not found.', null, 404);
            }
            if ((int) $booking['student_id'] !== (int) $student['id']) {
                $this->json(false, 'You are not authorized to review this booking.', null, 403);
            }

            if ($booking['status'] !== 'completed') {
                $this->json(false, 'You can only review completed sessions.', null, 409);
            }

            $reviewModel = new Review();
            if ($reviewModel->existsForBooking($bookingId)) {
                $this->json(false, 'You have already reviewed this session.', null, 409);
            }

            $tutorId = (int) $booking['tutor_id'];
            $comment = isset($body['comment']) ? trim((string) $body['comment']) : '';
            $reviewId = $reviewModel->create(
                $bookingId,
                (int) $student['id'],
                $tutorId,
                (int) $body['rating'],
                $comment !== '' ? $comment : null
            );
            $reviewModel->recalculateTutorRating($tutorId);

            $this->json(true, 'Review submitted. Thank you!', ['review_id' => $reviewId], 201);
        } catch (\PDOException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                $this->json(false, 'You have already reviewed this session.', null, 409);
            }
            log_error('BookingController::apiReview PDOException', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('BookingController::apiReview failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }
}
