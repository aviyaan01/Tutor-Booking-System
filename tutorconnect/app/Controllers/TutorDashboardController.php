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
use App\Models\Slot;
use App\Models\Subject;
use App\Models\TutorProfile;
use DateTimeImmutable;

class TutorDashboardController extends Controller
{
    public function index(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        $isVerified = false;
        $dashboard = [
            'stats' => ['pending' => 0, 'upcoming' => 0, 'completed' => 0, 'total_earnings' => 0.0],
            'pending' => [],
            'upcoming' => [],
            'past' => [],
        ];

        try {
            $profile = (new TutorProfile())->findByUserId((int) $tutor['id']);
            $isVerified = $profile !== null && (int) ($profile['verified'] ?? 0) === 1;
            $dashboard = (new Booking())->getDashboardForTutor((int) $tutor['id']);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::index failed to load dashboard', $e);
        }

        $this->render('tutor/dashboard', [
            'pageTitle' => 'Tutor Dashboard',
            'user' => $tutor,
            'isVerified' => $isVerified,
            'stats' => $dashboard['stats'],
            'pending' => $dashboard['pending'],
            'upcoming' => $dashboard['upcoming'],
            'past' => $dashboard['past'],
        ]);
    }

    public function showProfile(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        try {
            $profileModel = new TutorProfile();
            $profile = $profileModel->findByUserId((int) $tutor['id']);
            if (!$profile) {
                $profileModel->createDefault((int) $tutor['id']);
                $profile = $profileModel->findByUserId((int) $tutor['id']);
            }

            $subjects = (new Subject())->allActive();
            $errors = Session::get('_tutor_profile_errors', []);
            Session::remove('_tutor_profile_errors');

            $oldSubjectIds = Session::get('_tutor_profile_old_subjects', null);
            Session::remove('_tutor_profile_old_subjects');
            $selectedSubjectIds = is_array($oldSubjectIds)
                ? array_map('intval', $oldSubjectIds)
                : ($profile['subject_ids'] ?? []);

            $this->render('tutor/profile', [
                'pageTitle' => 'Tutor Profile Setup',
                'profile' => $profile,
                'subjects' => $subjects,
                'selectedSubjectIds' => $selectedSubjectIds,
                'errors' => is_array($errors) ? $errors : [],
            ]);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::showProfile failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function updateProfile(): void
    {
        $tutor = $this->requireRole(['tutor'], false);
        $this->requireCsrf(false);

        $bio = trim((string) ($_POST['bio'] ?? ''));
        $hourlyRate = trim((string) ($_POST['hourly_rate'] ?? ''));
        $mode = trim((string) ($_POST['mode'] ?? ''));
        $education = trim((string) ($_POST['education'] ?? ''));
        $experienceYears = trim((string) ($_POST['experience_years'] ?? ''));
        $rawSubjectIds = $_POST['subject_ids'] ?? [];
        if (!is_array($rawSubjectIds)) {
            $rawSubjectIds = [];
        }

        $validator = new Validator();
        $validator->validate([
            'bio' => $bio,
            'hourly_rate' => $hourlyRate,
            'mode' => $mode,
            'education' => $education,
            'experience_years' => $experienceYears,
        ], [
            'bio' => 'required|min:10|max:2000',
            'hourly_rate' => 'required|numeric',
            'mode' => 'required|in:online,offline,both',
            'education' => 'required|min:2|max:200',
            'experience_years' => 'required|numeric',
        ]);

        if ($hourlyRate !== '' && is_numeric($hourlyRate)) {
            $rateNum = (float) $hourlyRate;
            if ($rateNum <= 0 || $rateNum > 1000) {
                $validator->addError('hourly_rate', 'Hourly rate must be greater than 0 and at most 1000.');
            }
        }

        if ($experienceYears !== '') {
            $validator->intRange('experience_years', $experienceYears, 0, 60, 'Experience years');
        }

        $oldInput = [
            'bio' => $bio,
            'hourly_rate' => $hourlyRate,
            'mode' => $mode,
            'education' => $education,
            'experience_years' => $experienceYears,
        ];

        try {
            $subjectModel = new Subject();
            $validSubjectIds = $subjectModel->filterValidActiveIds($rawSubjectIds);

            if (empty($validSubjectIds)) {
                $validator->addError('subject_ids', 'Please select at least one active subject.');
            }

            if ($validator->fails()) {
                $this->failTutorProfile($validator->errors(), $oldInput, $rawSubjectIds);
            }

            $profileModel = new TutorProfile();
            $profileModel->saveTutorProfile((int) $tutor['id'], [
                'bio' => $bio,
                'hourly_rate' => (float) $hourlyRate,
                'mode' => $mode,
                'education' => $education,
                'experience_years' => (int) $experienceYears,
            ], $validSubjectIds);

            flash('success', 'Tutor profile updated successfully.');
            $this->redirect('tutor/profile');
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::updateProfile failed', $e);
            $this->failTutorProfile(['general' => 'Something went wrong, please try again.'], $oldInput, $rawSubjectIds);
        }
    }

    private function failTutorProfile(array $errors, array $oldInput, array $rawSubjectIds): never
    {
        Session::set('_tutor_profile_errors', $errors);
        Session::set('_tutor_profile_old_subjects', $rawSubjectIds);
        flash_old($oldInput);
        flash('error', reset($errors) ?: 'Please fix the highlighted errors.');
        $this->redirect('tutor/profile');
    }

    public function showAvailability(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        try {
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = defined('ITEMS_PER_PAGE') ? (int) ITEMS_PER_PAGE : 10;

            $slotModel = new Slot();
            $pagination = $slotModel->getUpcomingPaginated((int) $tutor['id'], $page, $perPage);

            $errors = Session::get('_avail_errors', []);
            Session::remove('_avail_errors');

            $this->render('tutor/availability', [
                'pageTitle' => 'Manage Availability',
                'slots' => $pagination['slots'],
                'pagination' => $pagination,
                'errors' => is_array($errors) ? $errors : [],
            ]);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::showAvailability failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function createAvailability(): void
    {
        $tutor = $this->requireRole(['tutor'], false);
        $this->requireCsrf(false);

        $date = trim((string) ($_POST['date'] ?? ''));
        $startTime = trim((string) ($_POST['start_time'] ?? ''));
        $endTime = trim((string) ($_POST['end_time'] ?? ''));

        $validator = new Validator();
        $validator->required([
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ], [
            'date' => 'Date',
            'start_time' => 'Start time',
            'end_time' => 'End time',
        ]);

        if ($date !== '') {
            $validator->dateFormat('date', $date, 'Y-m-d', 'Date');
        }
        if ($startTime !== '') {
            $validator->timeFormat('start_time', $startTime, 'H:i', 'Start time');
        }
        if ($endTime !== '') {
            $validator->timeFormat('end_time', $endTime, 'H:i', 'End time');
        }

        $oldInput = [
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ];

        if ($validator->fails()) {
            $this->failAvailability($validator->errors(), $oldInput);
        }

        $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$date} {$startTime}");
        $endDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$date} {$endTime}");
        $now = new DateTimeImmutable('now');

        if (!$startDt || !$endDt) {
            $validator->addError('date', 'Please provide a valid date and time.');
            $this->failAvailability($validator->errors(), $oldInput);
        }

        if ($startDt <= $now) {
            $validator->addError('start_time', 'Slot start time must be in the future.');
        }

        if ($endDt <= $startDt) {
            $validator->addError('end_time', 'End time must be after start time.');
        } else {
            $minutes = (int) (($endDt->getTimestamp() - $startDt->getTimestamp()) / 60);
            if ($minutes < 30) {
                $validator->addError('end_time', 'Slot duration must be at least 30 minutes.');
            } elseif ($minutes > 240) {
                $validator->addError('end_time', 'Slot duration cannot exceed 4 hours.');
            }
        }

        if ($validator->fails()) {
            $this->failAvailability($validator->errors(), $oldInput);
        }

        try {
            $tutorId = (int) $tutor['id'];
            $profileModel = new TutorProfile();
            if (!$profileModel->findByUserId($tutorId)) {
                $profileModel->createDefault($tutorId);
            }

            $startSql = $startDt->format('Y-m-d H:i:s');
            $endSql = $endDt->format('Y-m-d H:i:s');

            $slotModel = new Slot();
            if ($slotModel->hasOverlap($tutorId, $startSql, $endSql)) {
                $validator->addError('start_time', 'This slot overlaps an existing slot in your schedule.');
                $this->failAvailability($validator->errors(), $oldInput);
            }

            $slotModel->create($tutorId, $startSql, $endSql, 'open');
            flash('success', 'Availability slot added.');
            $this->redirect('tutor/availability');
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::createAvailability failed', $e);
            $this->failAvailability(['date' => 'Something went wrong, please try again.'], $oldInput);
        }
    }

    private function failAvailability(array $errors, array $oldInput): never
    {
        Session::set('_avail_errors', $errors);
        flash_old($oldInput);
        flash('error', reset($errors) ?: 'Please fix the highlighted errors.');
        $this->redirect('tutor/availability');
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
