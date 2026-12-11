<?php
/**
 * CourseController: public recorded courses catalog and course detail page.
 */

namespace App\Controllers;

use App\Controllers\Api\CourseApiController;
use App\Core\Controller;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Favorite;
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
            $userReview = null;

            if ($isStudent && $userId > 0) {
                $isEnrolled = (new Enrollment())->isEnrolled($userId, $courseId);
                if ($isEnrolled) {
                    $progressModel = new LessonProgress();
                    $progressPercent = $progressModel->percent($userId, $courseId);
                    $completedLessonIds = $progressModel->completedLessonIds($userId, $courseId);
                }
            }

            $reviewSummary = [
                'rating_avg' => (float) ($course['rating_avg'] ?? 0.0),
                'rating_count' => (int) ($course['rating_count'] ?? 0),
                'breakdown' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
            ];
            $reviewsPage = [
                'items' => [],
                'total' => 0,
                'page' => 1,
                'per_page' => CourseApiController::REVIEWS_PER_PAGE,
                'total_pages' => 1,
            ];
            try {
                $reviewModel = new CourseReview();
                $reviewSummary = $reviewModel->getSummaryForCourse($courseId);
                $reviewsPage = $reviewModel->paginateForCourse($courseId, 1, CourseApiController::REVIEWS_PER_PAGE);
                if ($isStudent && $isEnrolled && $userId > 0) {
                    $userReview = $reviewModel->findByCourseAndStudent($courseId, $userId);
                }
            } catch (\Throwable $re) {
                log_error('CourseController::show course reviews fetch skipped', $re);
            }

            $isFavorited = false;
            if ($isStudent && $userId > 0) {
                try {
                    $isFavorited = (new Favorite())->isFavorited($userId, 'course', $courseId);
                } catch (\Throwable $fe) {
                    $isFavorited = false;
                }
            }

            $canReview = $isStudent && $isEnrolled && count($completedLessonIds) >= 1;

            $aiReviewSummary = null;
            try {
                $totalCourseReviews = (int) ($reviewSummary['rating_count'] ?? 0);
                $aiReviewSummary = (new \App\Services\AiReviewSummaryService())->getForCourse($courseId, $totalCourseReviews);
            } catch (\Throwable $ase) {
                $aiReviewSummary = null;
            }

            $courseDescRaw = trim(strip_tags((string) ($course['description'] ?? '')));
            $courseMetaDesc = $courseDescRaw !== ''
                ? mb_substr($courseDescRaw, 0, 155)
                : ('Learn ' . (string) $course['title'] . ' on TutorConnect with ' . (string) ($course['tutor_name'] ?? 'a verified tutor') . '.');
            $courseOgImg = !empty($course['thumbnail'])
                ? course_thumb_url((string) $course['thumbnail'])
                : asset('img/og-default.png');

            $this->render('courses/show', [
                'pageTitle' => (string) $course['title'] . ' — Course',
                'metaDescription' => $courseMetaDesc,
                'ogType' => 'article',
                'ogImage' => $courseOgImg,
                'course' => $course,
                'lessons' => $lessons,
                'isPublished' => $isPublished,
                'isOwner' => $isOwner,
                'isAdmin' => $isAdmin,
                'isStudent' => $isStudent,
                'isEnrolled' => $isEnrolled,
                'progressPercent' => $progressPercent,
                'completedLessonIds' => $completedLessonIds,
                'reviewSummary' => $reviewSummary,
                'aiReviewSummary' => $aiReviewSummary,
                'reviewsPage' => $reviewsPage,
                'userReview' => $userReview,
                'canReview' => $canReview,
                'isFavorited' => $isFavorited,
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
