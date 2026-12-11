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

    /**
     * GET /bookings/{id}/calendar.ics
     * Downloads a valid RFC 5545 .ics calendar file for confirmed bookings (booking participants only).
     */
    public function calendarIcs(string $id): void
    {
        $user = auth();
        if (!$user || empty($user['id'])) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Forbidden');
        }

        if (!ctype_digit($id) || (int) $id <= 0) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Booking not found');
        }

        try {
            $bookingId = (int) $id;
            $userId = (int) $user['id'];
            $booking = (new Booking())->findForCalendar($bookingId);

            if (!$booking) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
                exit('Booking not found');
            }

            $isParticipant = ((int) ($booking['student_id'] ?? 0) === $userId)
                || ((int) ($booking['tutor_id'] ?? 0) === $userId);
            if (!$isParticipant) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                exit('Forbidden');
            }

            if (($booking['status'] ?? '') !== 'confirmed') {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                exit('Calendar export is only available for confirmed bookings.');
            }

            $startTs = strtotime((string) ($booking['start_time'] ?? ''));
            $endTs = strtotime((string) ($booking['end_time'] ?? ''));
            if ($startTs === false || $endTs === false || $endTs <= $startTs) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=utf-8');
                exit('Invalid booking schedule.');
            }

            $dtStamp = gmdate('Ymd\THis\Z');
            $dtStart = gmdate('Ymd\THis\Z', $startTs);
            $dtEnd = gmdate('Ymd\THis\Z', $endTs);

            $subject = trim((string) ($booking['subject_name'] ?? ''));
            $subjectLabel = $subject !== '' ? $subject : '1-on-1 Tutoring Session';
            $isStudentViewer = ((int) $booking['student_id'] === $userId);
            $partnerName = $isStudentViewer
                ? (string) ($booking['tutor_name'] ?? 'Tutor')
                : (string) ($booking['student_name'] ?? 'Student');
            $summary = APP_NAME . ': ' . $subjectLabel . ' with ' . $partnerName;

            $meetingLink = trim((string) ($booking['meeting_link'] ?? ''));
            $venueLabels = [
                'student_home' => "Student's home",
                'tutor_place' => "Tutor's place",
                'public_place' => 'Public place',
                'campus' => 'Campus',
            ];
            $venueKey = (string) ($booking['venue_type'] ?? '');
            $venueLabel = $venueLabels[$venueKey] ?? ($venueKey !== '' ? ucfirst(str_replace('_', ' ', $venueKey)) : '');
            $areaPath = trim((string) ($booking['location_breadcrumb'] ?? ($booking['area_path'] ?? ($booking['area_name'] ?? ''))));
            $meetingPlace = trim((string) ($booking['meeting_place'] ?? ''));

            $descLines = [
                APP_NAME . ' Confirmed Session',
                'Subject: ' . $subjectLabel,
                'Tutor: ' . (string) ($booking['tutor_name'] ?? 'Tutor'),
                'Student: ' . (string) ($booking['student_name'] ?? 'Student'),
            ];
            $locationLine = '';
            if ($meetingLink !== '') {
                $descLines[] = 'Mode: Online';
                $descLines[] = 'Meeting link: ' . $meetingLink;
                $locationLine = $meetingLink;
            } else {
                $descLines[] = 'Mode: In-person';
                $venueParts = array_values(array_filter([$venueLabel, $areaPath, $meetingPlace]));
                $venueText = !empty($venueParts) ? implode(' - ', $venueParts) : 'In-person venue (see dashboard)';
                $descLines[] = 'Venue: ' . $venueText;
                $locationLine = $venueText;
            }

            $description = implode("\n", $descLines);
            $uid = 'booking-' . $bookingId . '@tutorconnect.local';

            $icsLines = [
                'BEGIN:VCALENDAR',
                'VERSION:2.0',
                'PRODID:-//' . APP_NAME . '//Booking Calendar//EN',
                'CALSCALE:GREGORIAN',
                'METHOD:PUBLISH',
                'BEGIN:VEVENT',
                $this->foldIcsLine('UID:' . $uid),
                'DTSTAMP:' . $dtStamp,
                'DTSTART:' . $dtStart,
                'DTEND:' . $dtEnd,
                $this->foldIcsLine('SUMMARY:' . $this->escapeIcsText($summary)),
                $this->foldIcsLine('DESCRIPTION:' . $this->escapeIcsText($description)),
                $this->foldIcsLine('LOCATION:' . $this->escapeIcsText($locationLine)),
                'STATUS:CONFIRMED',
                'BEGIN:VALARM',
                'TRIGGER:-PT30M',
                'ACTION:DISPLAY',
                $this->foldIcsLine('DESCRIPTION:' . $this->escapeIcsText('Reminder: ' . $summary . ' starts in 30 minutes.')),
                'END:VALARM',
                'END:VEVENT',
                'END:VCALENDAR',
            ];

            $icsBody = implode("\r\n", $icsLines) . "\r\n";

            header('Content-Type: text/calendar; charset=utf-8');
            header('Content-Disposition: attachment; filename="tutorconnect-booking-' . $bookingId . '.ics"');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            echo $icsBody;
            exit;
        } catch (\Throwable $e) {
            log_error('BookingController::calendarIcs failed', $e);
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Could not generate calendar file.');
        }
    }

    private function escapeIcsText(string $text): string
    {
        $clean = str_replace(["\r\n", "\r"], "\n", $text);
        $clean = str_replace('\\', '\\\\', $clean);
        $clean = str_replace([',', ';'], ['\,', '\;'], $clean);
        return str_replace("\n", '\n', $clean);
    }

    private function foldIcsLine(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        return implode("\r\n ", str_split($line, 74));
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
