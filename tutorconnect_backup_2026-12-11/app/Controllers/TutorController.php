<?php
/**
 * TutorController: public tutor search, profile view, and availability slot API.
 */

namespace App\Controllers;

use App\Controllers\Api\TutorApiController;
use App\Core\Controller;
use App\Core\Validator;
use App\Models\Availability;
use App\Models\Favorite;
use App\Models\Location;
use App\Models\Review;
use App\Models\Slot;
use App\Models\Subject;
use App\Models\TutorLocation;
use App\Models\TutorPlan;
use App\Models\TutorProfile;
use App\Services\BookingService;
use DateTimeImmutable;
use DateTimeZone;

class TutorController extends Controller
{
    public function index(): void
    {
        try {
            $filters = TutorApiController::parseParams($_GET);
            $subjectModel = new Subject();
            $districts = [];
            try {
                $districts = (new Location())->allDistricts();
            } catch (\Throwable $le) {
                $districts = [];
            }

            $this->render('tutors/index', [
                'pageTitle' => 'Find a Tutor',
                'subjects' => $subjectModel->allActive(),
                'districts' => $districts,
                'filters' => $filters,
            ]);
        } catch (\Throwable $e) {
            log_error('TutorController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function apiSearch(): void
    {
        try {
            $filters = $this->extractSearchFilters();
            $tutorModel = new TutorProfile();
            $tutors = $tutorModel->search($filters);

            $this->json(true, 'Tutors loaded successfully.', ['tutors' => $tutors], 200);
        } catch (\Throwable $e) {
            log_error('TutorController::apiSearch failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function show(string $id): void
    {
        if (!ctype_digit($id)) {
            http_response_code(404);
            $pageTitle = 'Tutor Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return;
        }

        try {
            $tutorId = (int) $id;
            $tutorModel = new TutorProfile();
            $tutor = $tutorModel->findByUserId($tutorId);

            if (!$tutor || ($tutor['status'] ?? '') !== 'active' || (int) ($tutor['verified'] ?? 0) !== 1) {
                http_response_code(404);
                $pageTitle = 'Tutor Not Found';
                require dirname(__DIR__) . '/Views/errors/404.php';
                return;
            }

            $openSlots = (new Slot())->getOpenSlotsForTutor($tutorId);
            $slotsByDate = [];
            foreach ($openSlots as $slot) {
                $dateKey = date('Y-m-d', strtotime((string) $slot['start_time']));
                $slotsByDate[$dateKey][] = $slot;
            }

            $reviews = (new Review())->getForTutor($tutorId);
            $badges = [];
            $tutorAreas = [];
            $tutorVenues = [];
            try {
                $badges = $tutorModel->badges($tutorId);
                $tutorAreas = (new TutorLocation())->forTutor($tutorId);
                $vDetails = $tutorModel->findVerificationDetails($tutorId);
                $rawVenues = trim((string) ($vDetails['teaching_venues'] ?? ''));
                if ($rawVenues !== '') {
                    $tutorVenues = array_values(array_filter(array_map('trim', explode(',', $rawVenues))));
                }
            } catch (\Throwable $be) {
                $badges = [];
                $tutorAreas = [];
                $tutorVenues = [];
            }

            $isFavorited = false;
            $viewer = auth();
            if ($viewer && ($viewer['role'] ?? '') === 'student' && !empty($viewer['id'])) {
                try {
                    $isFavorited = (new Favorite())->isFavorited((int) $viewer['id'], 'tutor', $tutorId);
                } catch (\Throwable $fe) {
                    $isFavorited = false;
                }
            }

            $activePlans = [];
            $cheapestPlan = null;
            try {
                $planModel = new TutorPlan();
                $activePlans = $planModel->getForTutor($tutorId, true);
                $cheapestPlan = $planModel->cheapestActiveForTutor($tutorId);
            } catch (\Throwable $pe) {
                $activePlans = [];
                $cheapestPlan = null;
            }
            $trialFlag = defined('TRIAL_ENABLED') ? (bool) TRIAL_ENABLED : true;
            $trialEnabled = $trialFlag && ((float) ($tutor['hourly_rate'] ?? 0) > 0);

            $weeklyTimesByPlan = [];
            try {
                $availModel = new Availability();
                foreach ($activePlans as $plan) {
                    $pid = (int) ($plan['id'] ?? 0);
                    $mins = (int) ($plan['session_minutes'] ?? 60);
                    if ($pid > 0) {
                        $weeklyTimesByPlan[(string) $pid] = $availModel->candidateStartTimesByWeekday($tutorId, $mins);
                    }
                }
            } catch (\Throwable $ae) {
                $weeklyTimesByPlan = [];
            }

            $tzDhaka = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
            $todayDhaka = new DateTimeImmutable('today', $tzDhaka);
            $minStartDate = $todayDhaka->modify('+1 day')->format('Y-m-d');
            $maxStartDate = $todayDhaka->modify('+30 days')->format('Y-m-d');

            $preselectedPlanId = isset($_GET['plan']) && ctype_digit((string) $_GET['plan'])
                ? (int) $_GET['plan']
                : 0;

            $subNames = [];
            foreach ((array) ($tutor['subjects'] ?? []) as $sItem) {
                if (!empty($sItem['name'])) {
                    $subNames[] = (string) $sItem['name'];
                }
            }
            $subSnippet = !empty($subNames) ? implode(', ', array_slice($subNames, 0, 3)) : 'university subjects';
            $priceSnippet = $cheapestPlan !== null
                ? ('Monthly plans from ' . money((float) $cheapestPlan['price']) . '/month.')
                : 'Verified tutor on TutorConnect.';
            $tutorMetaDesc = trim((string) $tutor['name']) . ' teaches ' . $subSnippet . '. ' . $priceSnippet . ' View weekly availability and reviews.';
            $tutorOgImg = !empty($tutor['avatar']) ? upload_url((string) $tutor['avatar']) : asset('img/og-default.png');

            $aiReviewSummary = null;
            try {
                $totalReviews = max((int) ($tutor['review_count'] ?? 0), count($reviews));
                $aiReviewSummary = (new \App\Services\AiReviewSummaryService())->getForTutor($tutorId, $totalReviews, $reviews);
            } catch (\Throwable $ase) {
                $aiReviewSummary = null;
            }

            $this->render('tutors/show', [
                'pageTitle' => $tutor['name'] . ' — Verified Tutor',
                'metaDescription' => mb_substr($tutorMetaDesc, 0, 160),
                'ogType' => 'profile',
                'ogImage' => $tutorOgImg,
                'tutor' => $tutor,
                'badges' => $badges,
                'tutorAreas' => $tutorAreas,
                'tutorVenues' => $tutorVenues,
                'slotsByDate' => $slotsByDate,
                'reviews' => $reviews,
                'aiReviewSummary' => $aiReviewSummary,
                'isFavorited' => $isFavorited,
                'activePlans' => $activePlans,
                'cheapestPlan' => $cheapestPlan,
                'hasActivePlan' => $cheapestPlan !== null,
                'trialEnabled' => $trialEnabled,
                'weeklyTimesByPlan' => $weeklyTimesByPlan,
                'minStartDate' => $minStartDate,
                'maxStartDate' => $maxStartDate,
                'preselectedPlanId' => $preselectedPlanId,
            ]);
        } catch (\Throwable $e) {
            log_error('TutorController::show failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function apiSlots(string $id): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $date = trim((string) ($_GET['date'] ?? ''));
        $validator = new Validator();
        $validator->required(['date' => $date], ['date' => 'Date'])
            ->dateFormat('date', $date, 'Y-m-d', 'Date');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), null, 422);
        }

        try {
            $tutorId = (int) $id;
            $tutor = (new TutorProfile())->findByUserId($tutorId);
            if (!$tutor || ($tutor['status'] ?? '') !== 'active' || (int) ($tutor['verified'] ?? 0) !== 1) {
                $this->json(false, 'Tutor not found.', null, 404);
            }

            $allOpen = (new Slot())->getOpenSlotsForTutor($tutorId);
            $slots = [];
            foreach ($allOpen as $slot) {
                $startTs = strtotime((string) $slot['start_time']);
                $endTs = strtotime((string) $slot['end_time']);
                if ($startTs === false || $endTs === false) {
                    continue;
                }
                if (date('Y-m-d', $startTs) !== $date) {
                    continue;
                }
                $slots[] = [
                    'id' => (int) $slot['id'],
                    'start_time' => date('H:i', $startTs),
                    'end_time' => date('H:i', $endTs),
                    'label' => date('H:i', $startTs) . ' - ' . date('H:i', $endTs) . ' UTC',
                    'available' => true,
                ];
            }

            $this->json(true, 'Availability slots loaded.', [
                'date' => $date,
                'slots' => $slots,
            ], 200);
        } catch (\Throwable $e) {
            log_error('TutorController::apiSlots failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * GET /api/tutors/{id}/open-times?date=YYYY-MM-DD&minutes=60
     * Returns genuinely open GMT+6 start times for a tutor on a date (used by reschedule modal).
     */
    public function apiOpenTimes(string $id): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }
        $date = trim((string) ($_GET['date'] ?? ''));
        $minutes = (int) ($_GET['minutes'] ?? 60);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $minutes < 15 || $minutes > 240) {
            $this->json(false, 'Valid date (YYYY-MM-DD) and minutes are required.', null, 422);
        }

        try {
            $tutorId = (int) $id;
            $times = (new Availability())->openStartTimes($tutorId, $date, $minutes);
            $this->json(true, 'Open start times loaded.', [
                'date' => $date,
                'minutes' => $minutes,
                'timezone' => 'GMT+6 (Asia/Dhaka)',
                'times' => $times,
            ], 200);
        } catch (\Throwable $e) {
            log_error('TutorController::apiOpenTimes failed', $e);
            $this->json(false, 'Could not load open times.', null, 500);
        }
    }

    /**
     * GET /api/tutors/{id}/subscription-preview?plan=&days=&times=&start=
     * Server-authoritative generator of monthly subscription dates, pricing, and conflict flags.
     */
    public function apiSubscriptionPreview(string $id): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'This tutor is not accepting new students right now.', [
                'error_code' => 'tutor_not_bookable',
                'action_url' => url('tutors'),
                'action_label' => 'Find other tutors',
            ], 404);
        }

        $tutorId = (int) $id;
        $planParam = trim((string) ($_GET['plan'] ?? ''));
        $daysParam = trim((string) ($_GET['days'] ?? ''));
        $timesParam = trim((string) ($_GET['times'] ?? ''));
        $startParam = trim((string) ($_GET['start'] ?? ''));

        if ($planParam === '' || !ctype_digit($planParam)) {
            $this->json(false, 'Please select a valid monthly plan.', [
                'error_code' => 'plan_not_found',
                'focus_field' => 'plan',
                'action_url' => null,
                'action_label' => 'Choose another plan',
            ], 422);
        }

        try {
            $tutor = (new TutorProfile())->findByUserId($tutorId);
            if (!$tutor || ($tutor['status'] ?? '') !== 'active' || (int) ($tutor['verified'] ?? 0) !== 1) {
                $this->json(false, 'This tutor is not accepting new students right now.', [
                    'error_code' => 'tutor_not_bookable',
                    'action_url' => url('tutors'),
                    'action_label' => 'Find other tutors',
                ], 404);
            }

            $planModel = new TutorPlan();
            $planInt = (int) $planParam;
            $plan = $planModel->findById($planInt);
            if ($plan && (int) $plan['tutor_id'] === $tutorId && empty($plan['active'])) {
                $this->json(false, 'This plan is no longer available. Please choose another plan.', [
                    'error_code' => 'plan_disabled',
                    'action_url' => null,
                    'action_label' => 'Choose another plan',
                ], 409);
            }
            if (!$plan || (int) $plan['tutor_id'] !== $tutorId || empty($plan['active'])) {
                // Allow matching by classes_per_month (12 or 15) as fallback
                $plan = null;
                if (in_array($planInt, TutorPlan::ALLOWED_CLASSES, true)) {
                    foreach ($planModel->getForTutor($tutorId, true) as $candidate) {
                        if ((int) $candidate['classes_per_month'] === $planInt) {
                            $plan = $candidate;
                            break;
                        }
                    }
                }
            }
            if (!$plan) {
                $this->json(false, 'This plan is no longer available. Please choose another plan.', [
                    'error_code' => 'plan_not_found',
                    'action_url' => null,
                    'action_label' => 'Choose another plan',
                ], 404);
            }

            // Parse days (2..5 unique ISO weekdays 1..7) and matching times (HH:MM)
            $rawDays = array_values(array_filter(array_map('trim', explode(',', $daysParam)), static fn (string $v): bool => $v !== ''));
            $rawTimes = array_values(array_filter(array_map('trim', explode(',', $timesParam)), static fn (string $v): bool => $v !== ''));

            if (count($rawDays) < 2 || count($rawDays) > 5) {
                $this->json(false, 'Please select between 2 and 5 weekly days.', [
                    'error_code' => 'validation_error',
                    'focus_field' => 'days',
                    'action_url' => null,
                    'action_label' => 'Fix this',
                ], 422);
            }
            if (count($rawTimes) !== count($rawDays)) {
                $this->json(false, 'Please choose a start time for every selected weekday.', [
                    'error_code' => 'validation_error',
                    'focus_field' => 'days',
                    'action_url' => null,
                    'action_label' => 'Fix this',
                ], 422);
            }

            $dayTimeMap = [];
            foreach ($rawDays as $idx => $dStr) {
                if (!ctype_digit($dStr)) {
                    $this->json(false, 'Invalid weekday selected.', null, 422);
                }
                $dow = (int) $dStr;
                if ($dow < 1 || $dow > 7) {
                    $this->json(false, 'Weekdays must be between 1 (Mon) and 7 (Sun).', null, 422);
                }
                if (isset($dayTimeMap[$dow])) {
                    $this->json(false, 'Duplicate weekday selected.', null, 422);
                }

                $tStr = $rawTimes[$idx];
                if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $tStr)) {
                    $this->json(false, 'Each start time must be in HH:MM format.', null, 422);
                }
                $dayTimeMap[$dow] = $tStr;
            }

            // Validate start date in GMT+6 (earliest tomorrow, within 30 days)
            $tzDhaka = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
            $todayDhaka = new DateTimeImmutable('today', $tzDhaka);
            $minStart = $todayDhaka->modify('+1 day');
            $maxStart = $todayDhaka->modify('+30 days');

            $startDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $startParam, $tzDhaka);
            if (!$startDateObj || $startDateObj->format('Y-m-d') !== $startParam) {
                $this->json(false, 'Please choose a valid start date (YYYY-MM-DD).', null, 422);
            }
            if ($startDateObj < $minStart || $startDateObj > $maxStart) {
                $this->json(
                    false,
                    'Start date must be between ' . $minStart->format('Y-m-d') . ' and ' . $maxStart->format('Y-m-d') . '.',
                    null,
                    422
                );
            }

            $classesTotal = (int) $plan['classes_per_month'];
            $sessionMinutes = (int) $plan['session_minutes'];
            $totalPrice = round((float) $plan['price'], 2);
            $perClassPrice = round($totalPrice / max(1, $classesTotal), 2);
            $maxSpanDays = 42;

            $availModel = new Availability();
            try {
                (new \App\Services\SubscriptionService())->expireStalePending($tutorId);
            } catch (\Throwable $expErr) {
                // Non-fatal: continue preview with current slot state
            }
            $sessions = [];
            $conflicts = [];

            for ($offset = 0; $offset < $maxSpanDays && count($sessions) < $classesTotal; $offset++) {
                $curDate = $startDateObj->modify("+{$offset} days");
                $dow = (int) $curDate->format('N');
                if (!isset($dayTimeMap[$dow])) {
                    continue;
                }

                $dateStr = $curDate->format('Y-m-d');
                $startTime = $dayTimeMap[$dow];
                $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $startTime, $tzDhaka);
                $endTime = $startDt ? $startDt->modify("+{$sessionMinutes} minutes")->format('H:i') : $startTime;

                $openTimes = $availModel->openStartTimes($tutorId, $dateStr, $sessionMinutes);
                $isOpen = in_array($startTime, $openTimes, true);

                $sessionItem = [
                    'index' => count($sessions) + 1,
                    'date' => $dateStr,
                    'day_of_week' => $dow,
                    'day_short' => $curDate->format('D'),
                    'day_label' => $curDate->format('D, M j, Y'),
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'conflict' => !$isOpen,
                    'conflict_reason' => $isOpen ? null : 'This time is unavailable or already booked.',
                ];

                $sessions[] = $sessionItem;
                if (!$isOpen) {
                    $conflicts[] = $sessionItem;
                }
            }

            $spanExceeded = count($sessions) < $classesTotal;
            $hasConflicts = !empty($conflicts);
            $endDate = !empty($sessions) ? $sessions[count($sessions) - 1]['date'] : null;
            $endDateLabel = $endDate
                ? (DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tzDhaka)?->format('D, M j, Y') ?? $endDate)
                : null;

            $this->json(true, 'Subscription schedule preview generated.', [
                'plan' => [
                    'id' => (int) $plan['id'],
                    'classes_per_month' => $classesTotal,
                    'session_minutes' => $sessionMinutes,
                    'price' => $totalPrice,
                    'price_formatted' => money($totalPrice),
                    'per_class_price' => $perClassPrice,
                    'per_class_formatted' => money($perClassPrice),
                ],
                'start_date' => $startParam,
                'start_date_label' => $startDateObj->format('D, M j, Y'),
                'end_date' => $endDate,
                'end_date_label' => $endDateLabel,
                'classes_total' => $classesTotal,
                'generated_count' => count($sessions),
                'max_span_days' => $maxSpanDays,
                'span_exceeded' => $spanExceeded,
                'has_conflicts' => $hasConflicts,
                'conflict_count' => count($conflicts),
                'conflicts' => $conflicts,
                'can_continue' => !$hasConflicts && !$spanExceeded && count($sessions) === $classesTotal,
                'total_price' => $totalPrice,
                'total_price_formatted' => money($totalPrice),
                'per_class_price' => $perClassPrice,
                'per_class_formatted' => money($perClassPrice),
                'timezone' => 'GMT+6 (Asia/Dhaka)',
                'cancellation_policy' => 'Up to 2 free reschedules per subscription (at least 12 hours before a class). Unused future classes may be cancelled according to TutorConnect policy.',
                'sessions' => $sessions,
            ], 200);
        } catch (\Throwable $e) {
            log_error('TutorController::apiSubscriptionPreview failed', $e);
            $this->json(false, 'Could not generate schedule preview right now. Please try again.', null, 500);
        }
    }

    private function extractSearchFilters(): array
    {
        return [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'subject_id' => trim((string) ($_GET['subject_id'] ?? '')),
            'max_price' => trim((string) ($_GET['max_price'] ?? '')),
            'min_rating' => trim((string) ($_GET['min_rating'] ?? '')),
            'mode' => trim((string) ($_GET['mode'] ?? '')),
            'sort' => trim((string) ($_GET['sort'] ?? 'rating')),
        ];
    }
}
