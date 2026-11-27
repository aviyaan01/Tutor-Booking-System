<?php
/**
 * TutorDashboardController: tutor profile, weekly availability, and incoming booking management.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Availability;
use App\Models\Booking;
use App\Models\Subject;
use App\Models\TutorProfile;
use DateTimeImmutable;

class TutorDashboardController extends Controller
{
    public function index(): void
    {
        $tutor = $this->requireRole('tutor', false);

        try {
            $tutorId = (int) $tutor['id'];
            $profile = (new TutorProfile())->findByUserId($tutorId);
            $subjects = (new Subject())->allActive();
            $availability = (new Availability())->getForTutor($tutorId, false);
            $bookings = (new Booking())->getForTutor($tutorId);

            $this->render('tutor/dashboard', [
                'pageTitle' => 'Tutor Dashboard',
                'profile' => $profile,
                'subjects' => $subjects,
                'availability' => $availability,
                'bookings' => $bookings,
            ]);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function apiUpdateProfile(): void
    {
        $tutor = $this->requireRole('tutor', true);
        $this->requireCsrf(true);

        $name = trim((string) ($_POST['name'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $hourlyRate = $_POST['hourly_rate'] ?? '';
        $teachingMode = trim((string) ($_POST['teaching_mode'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $rawSubjectIds = $_POST['subject_ids'] ?? [];
        if (!is_array($rawSubjectIds)) {
            $rawSubjectIds = [];
        }

        $validator = new Validator();
        $validator->required([
            'name' => $name,
            'bio' => $bio,
            'hourly_rate' => $hourlyRate,
            'teaching_mode' => $teachingMode,
            'subject_ids' => $rawSubjectIds,
        ], [
            'name' => 'Full name',
            'bio' => 'Bio',
            'hourly_rate' => 'Hourly rate',
            'teaching_mode' => 'Teaching mode',
            'subject_ids' => 'Subjects',
        ])
            ->minLength('name', $name, 2, 'Full name')
            ->maxLength('name', $name, 100, 'Full name')
            ->minLength('bio', $bio, 10, 'Bio')
            ->maxLength('bio', $bio, 2000, 'Bio')
            ->numericRange('hourly_rate', $hourlyRate, 5, 500, 'Hourly rate')
            ->inArray('teaching_mode', $teachingMode, ['online', 'in_person', 'both'], 'Teaching mode')
            ->maxLength('location', $location, 120, 'Location');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        try {
            $activeSubjects = (new Subject())->allActive();
            $validSubjectIds = array_map(static fn($s) => (int) $s['id'], $activeSubjects);
            $selectedIds = array_values(array_unique(array_filter(
                array_map('intval', $rawSubjectIds),
                static fn($id) => in_array($id, $validSubjectIds, true)
            )));

            if (empty($selectedIds)) {
                $this->json(false, 'Please select at least one valid active subject.', null, 422);
            }

            $updateData = [
                'name' => $name,
                'bio' => $bio,
                'hourly_rate' => (float) $hourlyRate,
                'teaching_mode' => $teachingMode,
                'location' => $location,
            ];

            // Optional avatar image upload.
            if (!empty($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $uploadResult = $this->handleAvatarUpload($_FILES['avatar']);
                if (!$uploadResult['ok']) {
                    $this->json(false, $uploadResult['message'], null, 422);
                }
                $updateData['avatar_path'] = $uploadResult['filename'];
            }

            $profileModel = new TutorProfile();
            $profileModel->updateProfile((int) $tutor['id'], $updateData, $selectedIds);

            // Sync updated name in session.
            $sessionUser = Session::user();
            if ($sessionUser) {
                $sessionUser['name'] = $name;
                Session::set('user', $sessionUser);
            }

            $updated = $profileModel->findByUserId((int) $tutor['id']);
            $this->json(true, 'Profile updated successfully.', ['profile' => $updated], 200);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::apiUpdateProfile failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiAddAvailability(): void
    {
        $tutor = $this->requireRole('tutor', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $day = $body['day_of_week'] ?? '';
        $start = trim((string) ($body['start_time'] ?? ''));
        $end = trim((string) ($body['end_time'] ?? ''));

        $validator = new Validator();
        $validator->required($body, [
            'day_of_week' => 'Day of week',
            'start_time' => 'Start time',
            'end_time' => 'End time',
        ])
            ->intRange('day_of_week', $day, 1, 7, 'Day of week')
            ->timeFormat('start_time', $start, 'H:i', 'Start time')
            ->timeFormat('end_time', $end, 'H:i', 'End time');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        $startDt = DateTimeImmutable::createFromFormat('H:i', $start);
        $endDt = DateTimeImmutable::createFromFormat('H:i', $end);
        $diffMinutes = (int) (($endDt->getTimestamp() - $startDt->getTimestamp()) / 60);
        $slotMinutes = (int) app_config('slot_minutes', 60);

        if ($diffMinutes < $slotMinutes) {
            $this->json(false, "Availability window must be at least {$slotMinutes} minutes long.", null, 422);
        }

        try {
            $availModel = new Availability();
            $tutorId = (int) $tutor['id'];
            $dayInt = (int) $day;
            $startSql = $startDt->format('H:i:s');
            $endSql = $endDt->format('H:i:s');

            if ($availModel->hasOverlappingWindow($tutorId, $dayInt, $startSql, $endSql)) {
                $this->json(false, 'This availability window overlaps an existing one on the same day.', null, 409);
            }

            $id = $availModel->create($tutorId, $dayInt, $startSql, $endSql);
            $windows = $availModel->getForTutor($tutorId, false);

            $this->json(true, 'Availability window added.', [
                'id' => $id,
                'availability' => $windows,
            ], 201);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::apiAddAvailability failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiToggleAvailability(string $id): void
    {
        $tutor = $this->requireRole('tutor', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid availability ID.', null, 400);
        }

        $active = !empty($body['is_active']);

        try {
            $availModel = new Availability();
            $ok = $availModel->toggleActive((int) $id, (int) $tutor['id'], $active);
            if (!$ok) {
                $this->json(false, 'Availability window not found.', null, 404);
            }

            $this->json(true, 'Availability updated.', ['is_active' => $active], 200);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::apiToggleAvailability failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiDeleteAvailability(string $id): void
    {
        $tutor = $this->requireRole('tutor', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid availability ID.', null, 400);
        }

        try {
            $availModel = new Availability();
            $ok = $availModel->delete((int) $id, (int) $tutor['id']);
            if (!$ok) {
                $this->json(false, 'Availability window not found.', null, 404);
            }

            $this->json(true, 'Availability window removed.', null, 200);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::apiDeleteAvailability failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    private function handleAvatarUpload(array $file): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Failed to upload image file.'];
        }

        $maxBytes = (int) app_config('max_upload_bytes', 2 * 1024 * 1024);
        if ($file['size'] > $maxBytes) {
            return ['ok' => false, 'message' => 'Profile photo must be 2 MB or smaller.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (!isset($allowed[$mime])) {
            return ['ok' => false, 'message' => 'Only JPG, PNG, or WEBP images are allowed.'];
        }

        $uploadDir = app_config('upload_dir');
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $filename = 'avatar_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
        $dest = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return ['ok' => false, 'message' => 'Could not save uploaded photo.'];
        }

        return ['ok' => true, 'filename' => $filename];
    }
}
