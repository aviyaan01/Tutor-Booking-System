<?php
/**
 * TutorDashboardController: tutor profile, weekly availability, and incoming booking management.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Availability;
use App\Models\Booking;
use App\Models\Institution;
use App\Models\Slot;
use App\Models\Subject;
use App\Models\TutorLocation;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\FileUploader;
use App\Services\SubscriptionService;
use App\Services\VerificationStatus;
use DateTimeImmutable;

class TutorDashboardController extends Controller
{
    public function index(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        $isVerified = false;
        $verificationStatus = VerificationStatus::UNVERIFIED;
        $studentExpiryDaysLeft = null;
        $studentValidUntil = null;
        $dashboard = [
            'stats' => ['pending' => 0, 'upcoming' => 0, 'completed' => 0, 'total_earnings' => 0.0],
            'pending' => [],
            'upcoming' => [],
            'past' => [],
        ];
        $profileStrength = [
            'percent' => 100,
            'completed' => 8,
            'total' => 8,
            'items' => [],
        ];

        try {
            $profileModel = new TutorProfile();
            $profile = $profileModel->findByUserId((int) $tutor['id']);
            $isVerified = $profile !== null && (int) ($profile['verified'] ?? 0) === 1;
            $verificationStatus = $isVerified ? VerificationStatus::VERIFIED : VerificationStatus::UNVERIFIED;
            try {
                $details = $profileModel->findVerificationDetails((int) $tutor['id']);
                if (!empty($details['verification_status'])) {
                    $verificationStatus = (string) $details['verification_status'];
                }
                if (
                    ($details['tutor_type'] ?? '') === 'student'
                    && $verificationStatus === VerificationStatus::VERIFIED
                    && !empty($details['student_valid_until'])
                ) {
                    $validTs = strtotime((string) $details['student_valid_until'] . ' 00:00:00 UTC');
                    $todayTs = strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC');
                    if ($validTs !== false && $todayTs !== false) {
                        $daysLeft = (int) floor(($validTs - $todayTs) / 86400);
                        if ($daysLeft >= 0 && $daysLeft < 30) {
                            $studentExpiryDaysLeft = $daysLeft;
                            $studentValidUntil = (string) $details['student_valid_until'];
                        }
                    }
                }
            } catch (\Throwable $ve) {
                // Keep compatibility if verification migration is not imported yet
            }
            $dashboard = (new Booking())->getDashboardForTutor((int) $tutor['id']);
            $profileStrength = $this->buildProfileStrength(
                (int) $tutor['id'],
                $tutor,
                $profile ?? [],
                $isVerified && $verificationStatus === VerificationStatus::VERIFIED
            );
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::index failed to load dashboard', $e);
        }

        $activeSubscriptions = [];
        $subscriptionAnalytics = [
            'commission_percent' => defined('COMMISSION_PERCENT') ? (int) COMMISSION_PERCENT : 10,
            'gross_total' => 0.0,
            'net_total' => 0.0,
            'this_month_gross' => 0.0,
            'this_month_net' => 0.0,
            'last_month_gross' => 0.0,
            'last_month_net' => 0.0,
            'active_students' => 0,
            'revenue_per_day' => [],
        ];
        try {
            $subService = new SubscriptionService();
            $allSubs = $subService->listForTutor((int) $tutor['id']);
            $activeSubscriptions = array_values(array_filter(
                $allSubs,
                static fn (array $s): bool => ($s['status'] ?? '') === 'active'
            ));
            $subscriptionAnalytics = $subService->getTutorAnalytics((int) $tutor['id']);
        } catch (\Throwable $se) {
            $activeSubscriptions = [];
        }

        $this->render('tutor/dashboard', [
            'pageTitle' => 'Tutor Dashboard',
            'user' => $tutor,
            'isVerified' => $isVerified,
            'verificationStatus' => $verificationStatus,
            'studentExpiryDaysLeft' => $studentExpiryDaysLeft,
            'studentValidUntil' => $studentValidUntil,
            'profileStrength' => $profileStrength,
            'stats' => $dashboard['stats'],
            'pending' => $dashboard['pending'],
            'upcoming' => $dashboard['upcoming'],
            'past' => $dashboard['past'],
            'activeSubscriptions' => $activeSubscriptions,
            'subscriptionAnalytics' => $subscriptionAnalytics,
        ]);
    }

    /**
     * Compute 8-item tutor profile strength (0-100%) on the server from existing data only.
     *
     * @param array<string, mixed> $tutor
     * @param array<string, mixed> $profile
     * @return array{
     *   percent: int,
     *   completed: int,
     *   total: int,
     *   items: array<int, array{key: string, label: string, done: bool, href: string}>
     * }
     */
    private function buildProfileStrength(int $tutorId, array $tutor, array $profile, bool $verificationDone): array
    {
        $hasPhoto = trim((string) ($profile['avatar'] ?? ($tutor['avatar'] ?? ''))) !== '';
        $hasBio = mb_strlen(trim((string) ($profile['bio'] ?? ''))) >= 10;
        $hasSubjects = !empty($profile['subjects']);
        $minRate = defined('MIN_HOURLY_RATE') ? (float) MIN_HOURLY_RATE : 1.0;
        $hasHourlyRate = (float) ($profile['hourly_rate'] ?? 0) >= $minRate;

        $pdo = Database::getConnection();

        // Check subjects fallback (include pending custom subjects if tutor has any)
        if (!$hasSubjects) {
            try {
                $stmtSub = $pdo->prepare('SELECT 1 FROM tutor_subjects WHERE tutor_id = ? LIMIT 1');
                $stmtSub->execute([$tutorId]);
                $hasSubjects = $stmtSub->fetchColumn() !== false;
            } catch (\Throwable $e) {
                $hasSubjects = false;
            }
        }

        // Teaching areas: done if at least 1 saved teaching area OR online-only mode
        $mode = strtolower(trim((string) ($profile['mode'] ?? 'online')));
        $hasTeachingAreas = ($mode === 'online');
        if (!$hasTeachingAreas) {
            try {
                $stmtLoc = $pdo->prepare('SELECT 1 FROM tutor_locations WHERE tutor_id = ? LIMIT 1');
                $stmtLoc->execute([$tutorId]);
                $hasTeachingAreas = $stmtLoc->fetchColumn() !== false;
            } catch (\Throwable $e) {
                $hasTeachingAreas = false;
            }
        }

        // Availability added: at least 1 upcoming open slot
        $hasAvailability = false;
        try {
            $stmtSlot = $pdo->prepare(
                "SELECT 1 FROM availability_slots WHERE tutor_id = ? AND status = 'open' AND start_time > NOW() LIMIT 1"
            );
            $stmtSlot->execute([$tutorId]);
            $hasAvailability = $stmtSlot->fetchColumn() !== false;
        } catch (\Throwable $e) {
            $hasAvailability = false;
        }

        // First course: at least 1 course created by tutor
        $hasFirstCourse = false;
        try {
            $stmtCourse = $pdo->prepare('SELECT 1 FROM courses WHERE tutor_id = ? LIMIT 1');
            $stmtCourse->execute([$tutorId]);
            $hasFirstCourse = $stmtCourse->fetchColumn() !== false;
        } catch (\Throwable $e) {
            $hasFirstCourse = false;
        }

        $items = [
            [
                'key' => 'photo',
                'label' => 'Profile photo',
                'done' => $hasPhoto,
                'href' => url('profile'),
            ],
            [
                'key' => 'bio',
                'label' => 'Bio',
                'done' => $hasBio,
                'href' => url('tutor/profile'),
            ],
            [
                'key' => 'subjects',
                'label' => 'Subjects',
                'done' => $hasSubjects,
                'href' => url('tutor/profile'),
            ],
            [
                'key' => 'hourly_rate',
                'label' => 'Hourly rate',
                'done' => $hasHourlyRate,
                'href' => url('tutor/profile'),
            ],
            [
                'key' => 'teaching_areas',
                'label' => 'Teaching areas',
                'done' => $hasTeachingAreas,
                'href' => url('tutor/profile') . '#tutorTeachingAreasCard',
            ],
            [
                'key' => 'availability',
                'label' => 'Availability added',
                'done' => $hasAvailability,
                'href' => url('tutor/availability'),
            ],
            [
                'key' => 'verification',
                'label' => 'Verification done',
                'done' => $verificationDone,
                'href' => url('tutor/verification'),
            ],
            [
                'key' => 'first_course',
                'label' => 'First course',
                'done' => $hasFirstCourse,
                'href' => url('tutor/courses'),
            ],
        ];

        $total = count($items);
        $completed = 0;
        foreach ($items as $it) {
            if ($it['done']) {
                $completed++;
            }
        }
        $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 100;

        return [
            'percent' => $percent,
            'completed' => $completed,
            'total' => $total,
            'items' => $items,
        ];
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

            $subjectModel = new Subject();
            $subjects = $subjectModel->allActive();
            $pendingSubjects = $subjectModel->pendingForTutor((int) $tutor['id']);
            $institutions = [];
            $verifDetails = [];
            $badges = [];
            $savedAreas = [];
            $stepperDone = ['profile' => false, 'verification' => false, 'areas' => false, 'submit' => false];
            try {
                $institutions = (new Institution())->activeList();
                $verifDetails = $profileModel->findVerificationDetails((int) $tutor['id']);
                $profile = array_merge($profile, $verifDetails);
                $badges = $profileModel->badges((int) $tutor['id']);
                $savedAreas = (new TutorLocation())->forTutor((int) $tutor['id']);
                $completeness = $profileModel->evaluateSetupCompleteness((int) $tutor['id']);
                $stepperDone = $completeness['stepper_done'];
            } catch (\Throwable $ve) {
                log_error('TutorDashboardController::showProfile verification details skipped', $ve);
            }

            $errors = Session::get('_tutor_profile_errors', []);
            Session::remove('_tutor_profile_errors');

            $typeErrors = Session::get('_tutor_type_errors', []);
            Session::remove('_tutor_type_errors');
            if (is_array($typeErrors) && !empty($typeErrors)) {
                $errors = array_merge(is_array($errors) ? $errors : [], $typeErrors);
            }

            $gateNotice = Session::get('_tutor_profile_gate_notice', null);
            Session::remove('_tutor_profile_gate_notice');

            $oldSubjectIds = Session::get('_tutor_profile_old_subjects', null);
            Session::remove('_tutor_profile_old_subjects');
            $selectedSubjectIds = is_array($oldSubjectIds)
                ? array_map('intval', $oldSubjectIds)
                : ($profile['subject_ids'] ?? []);

            $oldVenues = Session::get('_tutor_profile_old_venues', null);
            Session::remove('_tutor_profile_old_venues');

            $this->render('tutor/profile', [
                'pageTitle' => 'Tutor Profile Setup',
                'profile' => $profile,
                'subjects' => $subjects,
                'pendingSubjects' => $pendingSubjects,
                'institutions' => $institutions,
                'badges' => $badges,
                'savedAreas' => $savedAreas,
                'selectedSubjectIds' => $selectedSubjectIds,
                'oldVenues' => is_array($oldVenues) ? $oldVenues : null,
                'stepperDone' => $stepperDone,
                'gateNotice' => is_string($gateNotice) ? $gateNotice : null,
                'errors' => is_array($errors) ? $errors : [],
                'typeErrors' => is_array($typeErrors) ? $typeErrors : [],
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

        $tutorId = (int) $tutor['id'];

        // Identity & eligibility fields
        $tutorType = strtolower(trim((string) ($_POST['tutor_type'] ?? '')));
        $instChoice = trim((string) ($_POST['institution_choice'] ?? ''));
        $instOther = trim((string) ($_POST['institution_other'] ?? ''));
        $studentValidUntil = trim((string) ($_POST['student_valid_until'] ?? ''));
        $isAdult = !empty($_POST['is_adult_confirmed']) && (string) $_POST['is_adult_confirmed'] !== '0';

        // Core profile fields
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $hourlyRate = trim((string) ($_POST['hourly_rate'] ?? ''));
        $mode = trim((string) ($_POST['mode'] ?? ''));
        $education = trim((string) ($_POST['education'] ?? ''));
        $experienceYears = trim((string) ($_POST['experience_years'] ?? ''));
        $rawSubjectIds = $_POST['subject_ids'] ?? [];
        if (!is_array($rawSubjectIds)) {
            $rawSubjectIds = [];
        }
        $rawKeepPendingIds = $_POST['keep_pending_subject_ids'] ?? [];
        if (!is_array($rawKeepPendingIds)) {
            $rawKeepPendingIds = [];
        }
        $rawCustomSubjects = trim((string) ($_POST['custom_subjects'] ?? ''));

        // Teaching areas & venues (when offline or both)
        $rawVenues = $_POST['venues'] ?? [];
        if (!is_array($rawVenues)) {
            $rawVenues = [];
        }
        $rawLocationIds = $_POST['location_ids'] ?? [];
        if (!is_array($rawLocationIds)) {
            $rawLocationIds = [];
        }

        $validator = new Validator();

        // 1. Validate identity & eligibility
        if (!in_array($tutorType, ['teacher', 'student'], true)) {
            $validator->addError('tutor_type', 'Please select Teacher or Student tutor.');
        }

        $institutionId = null;
        $institutionOtherClean = null;
        if ($instChoice === '') {
            $validator->addError('institution_choice', 'Please select your institution.');
        } elseif ($instChoice === 'other') {
            $len = mb_strlen($instOther);
            if ($len < 2 || $len > 150) {
                $validator->addError('institution_other', 'Please enter your institution name (2 to 150 characters).');
            } else {
                $institutionOtherClean = $instOther;
            }
        } elseif (ctype_digit($instChoice) && (int) $instChoice > 0) {
            $instRow = (new Institution())->findActiveById((int) $instChoice);
            if (!$instRow) {
                $validator->addError('institution_choice', 'Please choose a valid active institution.');
            } else {
                $institutionId = (int) $instRow['id'];
            }
        } else {
            $validator->addError('institution_choice', 'Please select a valid institution.');
        }

        $studentValidClean = null;
        if ($tutorType === 'student') {
            $maxYears = defined('STUDENT_MAX_YEARS') ? (int) STUDENT_MAX_YEARS : 6;
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $studentValidUntil);
            $today = new DateTimeImmutable('today');
            $maxDate = $today->modify("+{$maxYears} years");
            if (!$dt || $dt->format('Y-m-d') !== $studentValidUntil) {
                $validator->addError('student_valid_until', 'Please enter a valid future date for student status validity.');
            } elseif ($dt <= $today) {
                $validator->addError('student_valid_until', 'Student status valid-until date must be in the future.');
            } elseif ($dt > $maxDate) {
                $validator->addError('student_valid_until', "Student status valid-until date cannot be more than {$maxYears} years ahead.");
            } else {
                $studentValidClean = $dt->format('Y-m-d');
            }
        }

        if (!$isAdult) {
            $validator->addError('is_adult_confirmed', 'You must confirm that you are 18 years or older.');
        }

        // 2. Validate core profile fields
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
            $minRate = defined('MIN_HOURLY_RATE') ? (float) MIN_HOURLY_RATE : 100.0;
            $maxRate = defined('MAX_HOURLY_RATE') ? (float) MAX_HOURLY_RATE : 20000.0;
            if ($rateNum < $minRate || $rateNum > $maxRate) {
                $validator->addError('hourly_rate', 'Hourly rate must be between ' . money($minRate) . ' and ' . money($maxRate) . '.');
            }
        }

        if ($experienceYears !== '') {
            $validator->intRange('experience_years', $experienceYears, 0, 60, 'Experience years');
        }

        $oldInput = [
            'tutor_type' => $tutorType,
            'institution_choice' => $instChoice,
            'institution_other' => $instOther,
            'student_valid_until' => $studentValidUntil,
            'is_adult_confirmed' => $isAdult ? '1' : '0',
            'bio' => $bio,
            'hourly_rate' => $hourlyRate,
            'mode' => $mode,
            'education' => $education,
            'experience_years' => $experienceYears,
            'custom_subjects' => $rawCustomSubjects,
        ];

        $allowedVenues = ['student_home', 'tutor_place', 'public_place', 'campus'];
        $cleanVenues = array_values(array_unique(array_filter(
            array_map(static fn($v): string => trim((string) $v), $rawVenues),
            static fn(string $v): bool => in_array($v, $allowedVenues, true)
        )));

        try {
            $subjectModel = new Subject();
            $validSubjectIds = $subjectModel->filterValidActiveIds($rawSubjectIds);
            $keptPendingIds = $subjectModel->filterOwnedPendingIds($tutorId, $rawKeepPendingIds);
            $parsedCustom = Subject::parseCustomSubjects($rawCustomSubjects);

            if (!empty($parsedCustom['errors'])) {
                $validator->addError('custom_subjects', $parsedCustom['errors'][0]);
            }

            if (empty($validSubjectIds) && empty($keptPendingIds) && empty($parsedCustom['names'])) {
                $validator->addError('subject_ids', 'Please select at least one subject or add a custom subject.');
            }

            // 3. Validate teaching areas & venues if offline or both
            $validAreaIds = [];
            if (in_array($mode, ['offline', 'both'], true)) {
                if (empty($cleanVenues)) {
                    $validator->addError('venues', 'Please select at least one meeting venue for in-person sessions.');
                }

                $candidateAreaIds = array_values(array_unique(array_filter(
                    array_map('intval', $rawLocationIds),
                    static fn(int $id): bool => $id > 0
                )));

                $locModel = new \App\Models\Location();
                if (!empty($candidateAreaIds)) {
                    $validAreaIds = $locModel->filterValidAreaIds($candidateAreaIds);
                }

                $maxAreas = defined('MAX_TUTOR_AREAS') ? (int) MAX_TUTOR_AREAS : 5;
                if (empty($validAreaIds)) {
                    $validator->addError('location_ids', 'Please select at least one teaching area for in-person sessions.');
                } elseif (count($validAreaIds) > $maxAreas) {
                    $validator->addError('location_ids', "You can select at most {$maxAreas} teaching areas.");
                }
            }

            if ($validator->fails()) {
                Session::set('_tutor_profile_old_venues', $cleanVenues);
                $this->failTutorProfile($validator->errors(), $oldInput, $rawSubjectIds);
            }

            $typeResult = $this->processTutorTypeUpdate($tutorId, $_POST);
            if (!$typeResult['ok']) {
                Session::set('_tutor_profile_old_venues', $cleanVenues);
                $this->failTutorProfile($typeResult['errors'], $oldInput, $rawSubjectIds);
            }

            $profileModel = new TutorProfile();
            $saveResult = $profileModel->saveTutorProfile($tutorId, [
                'bio' => $bio,
                'hourly_rate' => (float) $hourlyRate,
                'mode' => $mode,
                'education' => $education,
                'experience_years' => (int) $experienceYears,
            ], $validSubjectIds, $parsedCustom['names'], $keptPendingIds);

            if (in_array($mode, ['offline', 'both'], true)) {
                (new TutorLocation())->replaceForTutor($tutorId, $validAreaIds);
                $profileModel->saveTeachingVenues($tutorId, $cleanVenues);
            }

            if (!empty($typeResult['data']['reset_occurred'])) {
                flash('warning', 'Profile saved. Because your tutor type or institution changed, please re-verify below.');
            } elseif (!empty($saveResult['created_pending'])) {
                flash('success', 'Profile saved and custom subject(s) submitted for admin review. Continue your verification steps below.');
            } else {
                flash('success', 'Profile saved! Continue with your verification steps below.');
            }
            $this->redirect('tutor/verification');
        } catch (\InvalidArgumentException $ie) {
            Session::set('_tutor_profile_old_venues', $cleanVenues);
            $this->failTutorProfile(['custom_subjects' => $ie->getMessage()], $oldInput, $rawSubjectIds);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::updateProfile failed', $e);
            Session::set('_tutor_profile_old_venues', $cleanVenues);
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
            $weeklyWindows = (new Availability())->getForTutor((int) $tutor['id'], false);

            $errors = Session::get('_avail_errors', []);
            Session::remove('_avail_errors');

            $this->render('tutor/availability', [
                'pageTitle' => 'Manage Availability',
                'slots' => $pagination['slots'],
                'pagination' => $pagination,
                'weeklyWindows' => $weeklyWindows,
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
        $tutor = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        $bio = trim((string) ($_POST['bio'] ?? ''));
        $hourlyRate = trim((string) ($_POST['hourly_rate'] ?? ''));
        $mode = trim((string) ($_POST['mode'] ?? ($_POST['teaching_mode'] ?? '')));
        $education = trim((string) ($_POST['education'] ?? ''));
        $experienceYears = trim((string) ($_POST['experience_years'] ?? '0'));
        $rawSubjectIds = $_POST['subject_ids'] ?? [];
        if (!is_array($rawSubjectIds)) {
            $rawSubjectIds = [];
        }
        $rawKeepPendingIds = $_POST['keep_pending_subject_ids'] ?? [];
        if (!is_array($rawKeepPendingIds)) {
            $rawKeepPendingIds = [];
        }
        $rawCustomSubjects = trim((string) ($_POST['custom_subjects'] ?? ''));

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
            $minRate = defined('MIN_HOURLY_RATE') ? (float) MIN_HOURLY_RATE : 100.0;
            $maxRate = defined('MAX_HOURLY_RATE') ? (float) MAX_HOURLY_RATE : 20000.0;
            if ($rateNum < $minRate || $rateNum > $maxRate) {
                $validator->addError('hourly_rate', 'Hourly rate must be between ' . money($minRate) . ' and ' . money($maxRate) . '.');
            }
        }
        if ($experienceYears !== '') {
            $validator->intRange('experience_years', $experienceYears, 0, 60, 'Experience years');
        }

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        try {
            $subjectModel = new Subject();
            $rawKeepPendingIds = $_POST['keep_pending_subject_ids'] ?? [];
            if (!is_array($rawKeepPendingIds)) {
                $rawKeepPendingIds = [];
            }
            $rawCustomSubjects = $_POST['custom_subjects'] ?? '';
            $parsedCustom = Subject::parseCustomSubjects($rawCustomSubjects);
            if (!empty($parsedCustom['errors'])) {
                $this->json(false, $parsedCustom['errors'][0], ['errors' => ['custom_subjects' => $parsedCustom['errors'][0]]], 422);
            }

            $selectedIds = $subjectModel->filterValidActiveIds($rawSubjectIds);
            $keptPendingIds = $subjectModel->filterOwnedPendingIds((int) $tutor['id'], $rawKeepPendingIds);
            if (empty($selectedIds) && empty($keptPendingIds) && empty($parsedCustom['names'])) {
                $this->json(false, 'Please select at least one subject or add a custom subject.', null, 422);
            }

            if (!empty($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $uploadResult = (new FileUploader())->uploadAvatar($_FILES['avatar'], $tutor['avatar'] ?? null);
                if (!$uploadResult['ok']) {
                    $this->json(false, $uploadResult['message'], null, 422);
                }
                (new User())->setAvatar((int) $tutor['id'], $uploadResult['filename']);
                $sessionUser = Session::user();
                if ($sessionUser) {
                    $sessionUser['avatar'] = $uploadResult['filename'];
                    Session::set('user', $sessionUser);
                }
            }

            $profileModel = new TutorProfile();
            $profileModel->saveTutorProfile((int) $tutor['id'], [
                'bio' => $bio,
                'hourly_rate' => (float) $hourlyRate,
                'mode' => $mode,
                'education' => $education,
                'experience_years' => (int) $experienceYears,
            ], $selectedIds, $parsedCustom['names'], $keptPendingIds);

            $updated = $profileModel->findByUserId((int) $tutor['id']);
            $updated['pending_subjects'] = $subjectModel->pendingForTutor((int) $tutor['id']);
            $this->json(true, 'Profile updated successfully.', ['profile' => $updated], 200);
        } catch (\InvalidArgumentException $ie) {
            $this->json(false, $ie->getMessage(), ['errors' => ['custom_subjects' => $ie->getMessage()]], 422);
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
        if (!$startDt || !$endDt || $endDt <= $startDt) {
            $this->json(false, 'End time must be after start time.', null, 422);
        }

        $diffMinutes = (int) (($endDt->getTimestamp() - $startDt->getTimestamp()) / 60);
        $minMinutes = 30;

        if ($diffMinutes < $minMinutes) {
            $this->json(false, "Availability window must be at least {$minMinutes} minutes long.", null, 422);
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
            $window = $availModel->findByIdForTutor($id, $tutorId);
            $windows = $availModel->getForTutor($tutorId, false);

            $this->json(true, 'Availability window added.', [
                'id' => $id,
                'window' => $window,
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
            $existing = $availModel->findByIdForTutor((int) $id, (int) $tutor['id']);
            if (!$existing) {
                $this->json(false, 'Availability window not found.', null, 404);
            }

            $availModel->toggleActive((int) $id, (int) $tutor['id'], $active);

            $this->json(true, $active ? 'Window resumed.' : 'Window paused.', [
                'id' => (int) $id,
                'is_active' => $active,
            ], 200);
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

    /**
     * POST /tutor/type — normal form fallback for saving tutor type, institution, student expiry, and 18+ confirmation.
     */
    public function saveType(): void
    {
        $tutor = $this->requireRole(['tutor'], false);
        $this->requireCsrf(false);

        $result = $this->processTutorTypeUpdate((int) $tutor['id'], $_POST);
        if (!$result['ok']) {
            Session::set('_tutor_type_errors', $result['errors']);
            flash_old($result['old']);
            flash('error', reset($result['errors']) ?: 'Please check your tutor type details.');
            $this->redirect('tutor/profile');
        }

        flash('success', $result['message']);
        $this->redirect('tutor/profile');
    }

    /**
     * POST /api/tutor/type — Fetch JSON endpoint for saving tutor type & institution with verification reset warning support.
     */
    public function apiSaveType(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $input = !empty($body) ? $body : $_POST;
        $result = $this->processTutorTypeUpdate((int) $tutor['id'], $input);

        if (!$result['ok']) {
            $firstError = reset($result['errors']) ?: 'Please check the form fields.';
            $this->json(false, $firstError, ['errors' => $result['errors']], 422);
        }

        $this->json(true, $result['message'], $result['data'], 200);
    }

    /**
     * Shared validation and persistence for tutor type, institution, student validity date, and 18+ confirmation.
     * Resets verification_status to 'unverified' (and verified = 0) if type or institution changes after verification.
     *
     * @return array{ok:bool, message:string, errors:array<string,string>, old:array<string,mixed>, data:array<string,mixed>}
     */
    private function processTutorTypeUpdate(int $tutorId, array $input): array
    {
        $tutorType = strtolower(trim((string) ($input['tutor_type'] ?? '')));
        $institutionChoice = trim((string) ($input['institution_choice'] ?? ($input['institution_id'] ?? '')));
        $institutionOther = trim((string) ($input['institution_other'] ?? ''));
        $studentValidUntil = trim((string) ($input['student_valid_until'] ?? ''));
        $isAdultRaw = $input['is_adult_confirmed'] ?? false;
        $isAdultConfirmed = ($isAdultRaw === true || $isAdultRaw === 1 || $isAdultRaw === '1' || $isAdultRaw === 'on' || $isAdultRaw === 'true');

        $errors = [];

        if (!in_array($tutorType, ['teacher', 'student'], true)) {
            $errors['tutor_type'] = 'Please select whether you are a Teacher or a Student tutor.';
        }

        $institutionId = null;
        $resolvedInstitutionName = '';
        if ($institutionChoice === '' || $institutionChoice === '0') {
            $errors['institution_choice'] = 'Please select your institution (or choose Other).';
        } elseif (strtolower($institutionChoice) === 'other') {
            $otherLen = mb_strlen($institutionOther);
            if ($otherLen < 2 || $otherLen > 150) {
                $errors['institution_other'] = 'Please enter your institution name (2–150 characters).';
            } else {
                $resolvedInstitutionName = $institutionOther;
            }
        } elseif (ctype_digit($institutionChoice) && (int) $institutionChoice > 0) {
            $inst = (new Institution())->findById((int) $institutionChoice);
            if (!$inst || empty($inst['is_active'])) {
                $errors['institution_choice'] = 'Selected institution is not available.';
            } else {
                $institutionId = (int) $inst['id'];
                $institutionOther = '';
                $resolvedInstitutionName = (string) $inst['name'];
            }
        } else {
            $errors['institution_choice'] = 'Please choose a valid institution.';
        }

        $cleanValidUntil = null;
        if ($tutorType === 'student') {
            $maxYears = defined('STUDENT_MAX_YEARS') ? (int) STUDENT_MAX_YEARS : 6;
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $studentValidUntil);
            $today = new DateTimeImmutable('today');
            $maxDate = $today->modify("+{$maxYears} years");

            if ($studentValidUntil === '' || !$dt || $dt->format('Y-m-d') !== $studentValidUntil) {
                $errors['student_valid_until'] = 'Please enter a valid graduation/student expiry date (YYYY-MM-DD).';
            } elseif ($dt <= $today) {
                $errors['student_valid_until'] = 'Student status valid-until date must be in the future.';
            } elseif ($dt > $maxDate) {
                $errors['student_valid_until'] = "Student status valid-until date cannot be more than {$maxYears} years ahead.";
            } else {
                $cleanValidUntil = $dt->format('Y-m-d');
            }
        }

        if (!$isAdultConfirmed) {
            $errors['is_adult_confirmed'] = 'You must confirm that you are 18 years or older to be a tutor.';
        }

        $old = [
            'tutor_type' => $tutorType,
            'institution_choice' => $institutionChoice,
            'institution_other' => $institutionOther,
            'student_valid_until' => $studentValidUntil,
            'is_adult_confirmed' => $isAdultConfirmed ? '1' : '0',
        ];

        if (!empty($errors)) {
            return ['ok' => false, 'message' => '', 'errors' => $errors, 'old' => $old, 'data' => []];
        }

        try {
            $profileModel = new TutorProfile();
            $current = $profileModel->findVerificationDetails($tutorId);

            $prevType = (string) ($current['tutor_type'] ?? '');
            $prevInstId = $current['institution_id'] !== null ? (int) $current['institution_id'] : null;
            $prevInstOther = trim((string) ($current['institution_other'] ?? ''));
            $prevStatus = (string) ($current['verification_status'] ?? VerificationStatus::UNVERIFIED);
            $wasVerified = ($prevStatus === VerificationStatus::VERIFIED || (int) ($current['verified'] ?? 0) === 1);

            $identityChanged = ($prevType !== $tutorType)
                || ($prevInstId !== $institutionId)
                || ($institutionId === null && strcasecmp($prevInstOther, $institutionOther) !== 0);

            $profileModel->saveTypeAndInstitution(
                $tutorId,
                $tutorType,
                $institutionId,
                $institutionId === null ? $institutionOther : null,
                $current['institution_email'] ?? null,
                $cleanValidUntil,
                true
            );

            $resetOccurred = false;
            if ($wasVerified && $identityChanged) {
                $profileModel->resetVerificationOnIdentityChange($tutorId);
                $resetOccurred = true;
            }

            $badges = $profileModel->badges($tutorId);
            $msg = $resetOccurred
                ? 'Tutor identity updated. Your verification status has been reset to Unverified — please re-verify to appear in public search.'
                : 'Tutor type and institution saved.';

            return [
                'ok' => true,
                'message' => $msg,
                'errors' => [],
                'old' => $old,
                'data' => [
                    'tutor_type' => $tutorType,
                    'institution_id' => $institutionId,
                    'institution_other' => $institutionId === null ? $institutionOther : null,
                    'institution_name' => $resolvedInstitutionName,
                    'student_valid_until' => $cleanValidUntil,
                    'is_adult_confirmed' => true,
                    'verification_status' => $badges['verification_status'],
                    'verified' => $badges['verification_status'] === VerificationStatus::VERIFIED ? 1 : 0,
                    'headline' => $badges['headline'],
                    'reset_occurred' => $resetOccurred,
                ],
            ];
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::processTutorTypeUpdate failed', $e);
            return [
                'ok' => false,
                'message' => '',
                'errors' => ['general' => 'Something went wrong while saving your details. Please try again.'],
                'old' => $old,
                'data' => [],
            ];
        }
    }

    /**
     * POST /api/tutor/locations — save offline/both tutor's teaching areas (max 5) and venue types.
     */
    public function apiSaveLocations(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $tutorId = (int) $tutor['id'];
        $rawIds = $body['location_ids'] ?? ($_POST['location_ids'] ?? []);
        $rawVenues = $body['venues'] ?? ($_POST['venues'] ?? []);

        if (!is_array($rawIds)) {
            $this->json(false, 'location_ids must be an array of area IDs.', null, 422);
        }
        if (!is_array($rawVenues)) {
            $this->json(false, 'venues must be an array of venue types.', null, 422);
        }

        $allowedVenues = ['student_home', 'tutor_place', 'public_place', 'campus'];
        $cleanVenues = [];
        foreach ($rawVenues as $v) {
            $val = strtolower(trim((string) $v));
            if ($val === '') {
                continue;
            }
            if (!in_array($val, $allowedVenues, true)) {
                $this->json(false, "Invalid teaching venue '{$val}'.", null, 422);
            }
            if (!in_array($val, $cleanVenues, true)) {
                $cleanVenues[] = $val;
            }
        }

        $cleanIds = [];
        foreach ($rawIds as $id) {
            if (!is_numeric($id) || (int) $id <= 0) {
                $this->json(false, 'All selected location IDs must be valid positive integers.', null, 422);
            }
            $intId = (int) $id;
            if (!in_array($intId, $cleanIds, true)) {
                $cleanIds[] = $intId;
            }
        }

        $maxAreas = defined('MAX_TUTOR_AREAS') ? (int) MAX_TUTOR_AREAS : 5;
        if (count($cleanIds) > $maxAreas) {
            $this->json(false, "You can select at most {$maxAreas} teaching areas.", null, 422);
        }

        try {
            $pdo = \App\Core\Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $profile = $profileModel->findByUserId($tutorId);
            $mode = strtolower(trim((string) ($profile['mode'] ?? 'online')));

            if (in_array($mode, ['offline', 'both'], true)) {
                if (empty($cleanIds)) {
                    $this->json(false, 'Please select at least 1 teaching area for in-person sessions.', null, 422);
                }
                if (empty($cleanVenues)) {
                    $this->json(false, 'Please select at least 1 teaching venue for in-person sessions.', null, 422);
                }
            }

            $locModel = new TutorLocation($pdo);

            $pdo->beginTransaction();
            try {
                $locModel->replaceForTutor($tutorId, $cleanIds);
                $profileModel->saveVerificationState($tutorId, [
                    'teaching_venues' => $cleanVenues,
                ]);
                $pdo->commit();
            } catch (\InvalidArgumentException $iae) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $this->json(false, $iae->getMessage(), null, 422);
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            $savedAreas = $locModel->forTutor($tutorId);

            $this->json(true, 'Teaching areas and venues saved.', [
                'areas' => $savedAreas,
                'venues' => $cleanVenues,
                'count' => count($savedAreas),
                'max_areas' => $maxAreas,
            ], 200);
        } catch (\Throwable $e) {
            log_error('TutorDashboardController::apiSaveLocations failed', $e);
            $this->json(false, 'Could not save teaching areas right now. Please try again.', null, 500);
        }
    }
}
