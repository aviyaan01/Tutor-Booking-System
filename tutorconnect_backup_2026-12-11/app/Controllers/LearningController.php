<?php
/**
 * LearningController: student enrolled courses list, course video player, and lesson completion API.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Services\Notifier;

class LearningController extends Controller
{
    public const PER_PAGE = 9;

    /**
     * GET /student/courses — paginated list of courses the student is enrolled in.
     */
    public function myCourses(): void
    {
        $student = $this->requireRole(['student'], false);

        try {
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $result = (new Enrollment())->forStudent((int) $student['id'], $page, self::PER_PAGE);
            $items = $result['items'] ?? [];

            // Ensure any already-100%-complete enrollment has a certificate code available
            $certModel = new Certificate();
            foreach ($items as &$item) {
                $lc = (int) ($item['lesson_count'] ?? 0);
                $cl = (int) ($item['completed_lessons'] ?? 0);
                if ($lc > 0 && $cl >= $lc && empty($item['certificate_code']) && !empty($item['enrollment_id'])) {
                    try {
                        $issued = $certModel->issueForEnrollment((int) $item['enrollment_id']);
                        $item['certificate_code'] = (string) ($issued['certificate']['code'] ?? '');
                    } catch (\Throwable $ce) {
                        log_error('LearningController::myCourses lazy certificate issue failed', $ce);
                    }
                }
            }
            unset($item);

            $this->render('student/courses', [
                'pageTitle' => 'My Courses',
                'enrollments' => $items,
                'page' => (int) ($result['page'] ?? 1),
                'totalPages' => (int) ($result['total_pages'] ?? 1),
                'total' => (int) ($result['total'] ?? 0),
            ]);
        } catch (\Throwable $e) {
            log_error('LearningController::myCourses failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /learn/{courseId} — two-column video player for enrolled students, course owner, or admin.
     */
    public function player(string $courseId): void
    {
        $user = $this->requireLogin(false);

        if (!ctype_digit($courseId) || (int) $courseId <= 0) {
            $this->render404();
            return;
        }

        try {
            $cid = (int) $courseId;
            $course = (new Course())->findById($cid);
            if (!$course) {
                $this->render404();
                return;
            }

            $userId = (int) ($user['id'] ?? 0);
            $role = (string) ($user['role'] ?? '');

            $isAdmin = ($role === 'admin');
            $isOwner = ($userId > 0 && $userId === (int) $course['tutor_id']);
            $isEnrolled = ($userId > 0 && (new Enrollment())->isEnrolled($userId, $cid));

            if (!$isEnrolled && !$isOwner && !$isAdmin) {
                http_response_code(403);
                $pageTitle = 'Forbidden';
                require dirname(__DIR__) . '/Views/errors/403.php';
                return;
            }

            $lessons = (new Lesson())->forCourse($cid);
            $canTrackProgress = ($role === 'student' && $isEnrolled);
            $completedIds = [];
            $progressPercent = 0;
            $certificate = null;

            if ($canTrackProgress) {
                $progressModel = new LessonProgress();
                $completedIds = $progressModel->completedLessonIds($userId, $cid);
                $progressPercent = $progressModel->percent($userId, $cid);

                try {
                    $certModel = new Certificate();
                    $certificate = $certModel->findByStudentAndCourse($userId, $cid);
                    if (!$certificate && count($lessons) > 0 && count($completedIds) >= count($lessons)) {
                        $enrollmentRow = (new Enrollment())->findByStudentAndCourse($userId, $cid);
                        if ($enrollmentRow) {
                            $issued = $certModel->issueForEnrollment((int) $enrollmentRow['id']);
                            $certificate = $issued['certificate'];
                        }
                    }
                } catch (\Throwable $ce) {
                    log_error('LearningController::player certificate lookup failed', $ce);
                }
            }

            $requestedLessonId = isset($_GET['lesson']) && ctype_digit((string) $_GET['lesson'])
                ? (int) $_GET['lesson']
                : 0;

            $this->render('learn/player', [
                'pageTitle' => (string) $course['title'] . ' — Learn',
                'course' => $course,
                'lessons' => $lessons,
                'completedIds' => $completedIds,
                'progressPercent' => $progressPercent,
                'canTrackProgress' => $canTrackProgress,
                'isOwner' => $isOwner,
                'isAdmin' => $isAdmin,
                'requestedLessonId' => $requestedLessonId,
                'certificate' => $certificate,
            ]);
        } catch (\Throwable $e) {
            log_error('LearningController::player failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /api/lessons/{id}/complete — mark a lesson completed for an enrolled student.
     */
    public function apiComplete(string $id): void
    {
        $this->handleProgressToggle($id, true);
    }

    /**
     * POST /api/lessons/{id}/uncomplete — unmark a completed lesson for an enrolled student.
     */
    public function apiUncomplete(string $id): void
    {
        $this->handleProgressToggle($id, false);
    }

    private function handleProgressToggle(string $id, bool $markComplete): void
    {
        $student = $this->requireRole(['student'], true);
        $this->requireCsrf(true);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Lesson not found.', null, 404);
        }

        try {
            $lessonId = (int) $id;
            $lesson = (new Lesson())->findById($lessonId);
            if (!$lesson) {
                $this->json(false, 'Lesson not found.', null, 404);
            }

            $studentId = (int) $student['id'];
            $courseId = (int) $lesson['course_id'];

            $enrollmentRow = (new Enrollment())->findByStudentAndCourse($studentId, $courseId);
            if (!$enrollmentRow) {
                $this->json(false, 'You must be enrolled in this course to track lesson progress.', null, 403);
            }

            $progressModel = new LessonProgress();
            if ($markComplete) {
                $progressModel->markComplete($studentId, $lessonId);
            } else {
                $progressModel->unmark($studentId, $lessonId);
            }

            $completedIds = $progressModel->completedLessonIds($studentId, $courseId);
            $percent = $progressModel->percent($studentId, $courseId);
            $totalCount = count((new Lesson())->forCourse($courseId));

            $certificateCode = null;
            $certificateUrl = null;
            $certificateNewlyIssued = false;

            try {
                $certModel = new Certificate();
                if ($markComplete && $totalCount > 0 && count($completedIds) >= $totalCount) {
                    $issued = $certModel->issueForEnrollment((int) $enrollmentRow['id']);
                    $certificateCode = (string) ($issued['certificate']['code'] ?? '');
                    $certificateNewlyIssued = !empty($issued['created']);
                    if ($certificateNewlyIssued && $certificateCode !== '') {
                        $courseRow = (new Course())->findById($courseId);
                        $courseTitle = (string) ($courseRow['title'] ?? 'your course');
                        (new Notifier())->notify(
                            $studentId,
                            "Congratulations! You completed \"{$courseTitle}\" and earned certificate #{$certificateCode}."
                        );
                    }
                } else {
                    $existingCert = $certModel->findByEnrollmentId((int) $enrollmentRow['id']);
                    if ($existingCert) {
                        $certificateCode = (string) $existingCert['code'];
                    }
                }
                if ($certificateCode !== null && $certificateCode !== '') {
                    $certificateUrl = url('certificate/' . $certificateCode);
                }
            } catch (\Throwable $ce) {
                log_error('LearningController::handleProgressToggle certificate handling failed', $ce);
            }

            $this->json(
                true,
                $certificateNewlyIssued
                    ? 'Course completed! Your certificate has been issued.'
                    : ($markComplete ? 'Lesson marked as complete.' : 'Lesson marked as incomplete.'),
                [
                    'lesson_id' => $lessonId,
                    'course_id' => $courseId,
                    'completed' => $markComplete,
                    'percent' => $percent,
                    'completed_count' => count($completedIds),
                    'total_count' => $totalCount,
                    'completed_lesson_ids' => $completedIds,
                    'certificate_code' => $certificateCode,
                    'certificate_url' => $certificateUrl,
                    'certificate_newly_issued' => $certificateNewlyIssued,
                ],
                200
            );
        } catch (\Throwable $e) {
            log_error('LearningController::handleProgressToggle failed', $e);
            $this->json(false, 'Could not update lesson progress. Please try again.', null, 500);
        }
    }

    private function render404(): void
    {
        http_response_code(404);
        $pageTitle = 'Course Not Found';
        require dirname(__DIR__) . '/Views/errors/404.php';
    }
}
