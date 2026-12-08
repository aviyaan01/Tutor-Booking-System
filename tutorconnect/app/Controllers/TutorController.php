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
use App\Models\TutorProfile;
use App\Services\BookingService;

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

            $this->render('tutors/show', [
                'pageTitle' => $tutor['name'] . ' — Tutor Profile',
                'tutor' => $tutor,
                'badges' => $badges,
                'tutorAreas' => $tutorAreas,
                'tutorVenues' => $tutorVenues,
                'slotsByDate' => $slotsByDate,
                'reviews' => $reviews,
                'isFavorited' => $isFavorited,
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
