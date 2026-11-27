<?php
/**
 * TutorController: public tutor search, profile view, and availability slot API.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Validator;
use App\Models\Availability;
use App\Models\Review;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Services\BookingService;

class TutorController extends Controller
{
    public function index(): void
    {
        try {
            $filters = $this->extractSearchFilters();
            $subjectModel = new Subject();
            $tutorModel = new TutorProfile();

            $this->render('tutors/index', [
                'pageTitle' => 'Find a Tutor',
                'subjects' => $subjectModel->allActive(),
                'tutors' => $tutorModel->search($filters),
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

            if (!$tutor || (int) $tutor['is_active'] !== 1 || (int) $tutor['is_verified'] !== 1) {
                http_response_code(404);
                $pageTitle = 'Tutor Not Found';
                require dirname(__DIR__) . '/Views/errors/404.php';
                return;
            }

            $availability = (new Availability())->getForTutor($tutorId, true);
            $reviews = (new Review())->getForTutor($tutorId);

            $this->render('tutors/show', [
                'pageTitle' => $tutor['name'] . ' — Tutor Profile',
                'tutor' => $tutor,
                'availability' => $availability,
                'reviews' => $reviews,
                'defaultDate' => date('Y-m-d', strtotime('+1 day')),
            ]);
        } catch (\Throwable $e) {
            log_error('TutorController::show failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function apiSlots(string $id): void
    {
        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid tutor ID.', null, 400);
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
            if (!$tutor || (int) $tutor['is_active'] !== 1 || (int) $tutor['is_verified'] !== 1) {
                $this->json(false, 'Tutor not found.', null, 404);
            }

            $slotMinutes = (int) app_config('slot_minutes', 60);
            $service = new BookingService(null, $slotMinutes);
            $slots = $service->getAvailableSlots($tutorId, $date);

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
