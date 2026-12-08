<?php
/**
 * FavoriteController: student saved tutors & courses page (GET /student/saved)
 * and toggle API (POST /api/favorites/toggle).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Course;
use App\Models\Favorite;
use App\Models\TutorProfile;

class FavoriteController extends Controller
{
    /**
     * GET /student/saved — Saved Tutors & Courses tabs for logged-in student.
     */
    public function index(): void
    {
        $student = $this->requireRole(['student'], false);
        $userId = (int) ($student['id'] ?? 0);

        $savedTutors = [];
        $savedCourses = [];
        try {
            $favModel = new Favorite();
            $savedTutors = $favModel->getSavedTutorsForUser($userId);
            $savedCourses = $favModel->getSavedCoursesForUser($userId);
        } catch (\Throwable $e) {
            log_error('FavoriteController::index failed', $e);
        }

        $activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'tutors')));
        if (!in_array($activeTab, ['tutors', 'courses'], true)) {
            $activeTab = 'tutors';
        }

        $this->render('student/saved', [
            'pageTitle' => 'Saved Tutors & Courses',
            'savedTutors' => $savedTutors,
            'savedCourses' => $savedCourses,
            'activeTab' => $activeTab,
        ]);
    }

    /**
     * POST /api/favorites/toggle — Student-only toggle for saving/unsaving a tutor or course.
     */
    public function apiToggle(): void
    {
        $this->requireCsrf(true);
        $student = $this->requireRole(['student'], true);
        $userId = (int) ($student['id'] ?? 0);

        $raw = file_get_contents('php://input');
        $input = json_decode(is_string($raw) ? $raw : '', true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $type = strtolower(trim((string) ($input['type'] ?? '')));
        $rawId = $input['target_id'] ?? null;
        $targetId = is_numeric($rawId) ? (int) $rawId : 0;

        if (!in_array($type, Favorite::VALID_TYPES, true) || $targetId <= 0) {
            $this->json(false, 'Invalid favorite target.', null, 422);
        }

        try {
            $favModel = new Favorite();
            $alreadySaved = $favModel->isFavorited($userId, $type, $targetId);

            // Validate target exists when adding a new favorite (always allow removing an existing favorite)
            if (!$alreadySaved) {
                if ($type === 'tutor') {
                    $tutor = (new TutorProfile())->findByUserId($targetId);
                    if (!$tutor || ($tutor['status'] ?? '') !== 'active' || (int) ($tutor['verified'] ?? 0) !== 1) {
                        $this->json(false, 'Tutor not found.', null, 404);
                    }
                } else {
                    $course = (new Course())->findById($targetId);
                    if (!$course || ($course['status'] ?? '') !== 'published') {
                        $this->json(false, 'Course not found.', null, 404);
                    }
                }
            }

            $saved = $favModel->toggle($userId, $type, $targetId);
            $label = $type === 'tutor' ? 'Tutor' : 'Course';

            $this->json(
                true,
                $saved ? "{$label} saved to your list." : "{$label} removed from saved.",
                [
                    'saved' => $saved,
                    'type' => $type,
                    'target_id' => $targetId,
                ],
                200
            );
        } catch (\Throwable $e) {
            log_error('FavoriteController::apiToggle failed', $e);
            $this->json(false, 'Could not update saved item. Please try again.', null, 500);
        }
    }
}
