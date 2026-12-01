<?php
/**
 * CourseController: public recorded courses catalog and course detail page.
 */

namespace App\Controllers;

use App\Controllers\Api\CourseApiController;
use App\Core\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Subject;

class CourseController extends Controller
{
    public function index(): void
    {
        try {
            $filters = CourseApiController::parseParams($_GET);
            $subjects = (new Subject())->allActive();

            $this->render('courses/index', [
                'pageTitle' => 'Browse Courses',
                'subjects' => $subjects,
                'filters' => $filters,
            ]);
        } catch (\Throwable $e) {
            log_error('CourseController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /courses/{id} — show a published course (or allow owner/admin to preview non-published courses).
     */
    public function show(string $id): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->render404();
            return;
        }

        try {
            $courseId = (int) $id;
            $course = (new Course())->findById($courseId);
            if (!$course) {
                $this->render404();
                return;
            }

            $user = auth();
            $userId = $user ? (int) ($user['id'] ?? 0) : 0;
            $userRole = $user ? (string) ($user['role'] ?? '') : '';

            $isOwner = ($user !== null && $userId === (int) $course['tutor_id']);
            $isAdmin = ($user !== null && $userRole === 'admin');
            $isPublished = (($course['status'] ?? '') === 'published');

            if (!$isPublished && !$isOwner && !$isAdmin) {
                $this->render404();
                return;
            }

            $lessons = (new Lesson())->forCourse($courseId);

            $isStudent = ($user !== null && $userRole === 'student');
            $isEnrolled = false;
            $progressPercent = 0;
            $completedLessonIds = [];

            if ($isStudent && $userId > 0) {
                $isEnrolled = (new Enrollment())->isEnrolled($userId, $courseId);
                if ($isEnrolled) {
                    $progressModel = new LessonProgress();
                    $progressPercent = $progressModel->percent($userId, $courseId);
                    $completedLessonIds = $progressModel->completedLessonIds($userId, $courseId);
                }
            }

            $this->render('courses/show', [
                'pageTitle' => (string) $course['title'],
                'course' => $course,
                'lessons' => $lessons,
                'isPublished' => $isPublished,
                'isOwner' => $isOwner,
                'isAdmin' => $isAdmin,
                'isStudent' => $isStudent,
                'isEnrolled' => $isEnrolled,
                'progressPercent' => $progressPercent,
                'completedLessonIds' => $completedLessonIds,
            ]);
        } catch (\Throwable $e) {
            log_error('CourseController::show failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    private function render404(): void
    {
        http_response_code(404);
        $pageTitle = 'Course Not Found';
        require dirname(__DIR__) . '/Views/errors/404.php';
    }
}
