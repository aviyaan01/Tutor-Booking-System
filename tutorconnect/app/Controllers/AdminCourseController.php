<?php
/**
 * AdminCourseController: admin-only course moderation (list, inspect lessons, approve, reject, unpublish).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\Notifier;

class AdminCourseController extends Controller
{
    public const PER_PAGE = 10;

    /**
     * GET /admin/courses — render the course moderation panel.
     */
    public function index(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/courses', [
            'pageTitle' => 'Moderate Courses',
            'user' => $admin,
            'activeAdminNav' => 'courses',
        ]);
    }

    /**
     * GET /api/admin/courses?status=pending|published|rejected&q=&page=
     */
    public function apiList(): void
    {
        $this->requireRole(['admin'], true);

        try {
            $status = strtolower(trim((string) ($_GET['status'] ?? 'pending')));
            $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
            $page = max(1, (int) ($_GET['page'] ?? 1));

            $result = (new Course())->listForAdmin($status, $q, $page, self::PER_PAGE);
            $result['items'] = array_map(static function (array $item): array {
                $item['thumbnail_url'] = !empty($item['thumbnail'])
                    ? course_thumb_url((string) $item['thumbnail'])
                    : null;
                return $item;
            }, $result['items']);

            $this->json(true, 'Courses loaded.', $result, 200);
        } catch (\Throwable $e) {
            log_error('AdminCourseController::apiList failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * GET /api/admin/courses/{id} — return course description and ordered lessons with /video/{id} URLs for review.
     */
    public function apiDetail(string $id): void
    {
        $this->requireRole(['admin'], true);

        $course = $this->findCourseOrAbort($id);
        if (!$course) {
            return;
        }

        try {
            $course['thumbnail_url'] = !empty($course['thumbnail'])
                ? course_thumb_url((string) $course['thumbnail'])
                : null;

            $lessons = (new Lesson())->forCourse((int) $course['id']);
            $lessons = array_map(static function (array $lesson): array {
                $lesson['video_url'] = url('video/' . (int) $lesson['id']);
                return $lesson;
            }, $lessons);

            $this->json(true, 'Course details loaded.', [
                'course' => $course,
                'lessons' => $lessons,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminCourseController::apiDetail failed', $e);
            $this->json(false, 'Could not load course details.', null, 500);
        }
    }

    /**
     * POST /api/admin/courses/{id}/approve — pending -> published, notifies tutor.
     */
    public function apiApprove(string $id): void
    {
        $this->requireRole(['admin'], true);
        $this->requireCsrf(true);

        $course = $this->findCourseOrAbort($id);
        if (!$course) {
            return;
        }

        if ((string) ($course['status'] ?? '') !== 'pending') {
            $this->json(false, 'Only pending courses can be approved.', null, 422);
        }

        try {
            $courseModel = new Course();
            $courseId = (int) $course['id'];
            $courseModel->setStatus($courseId, 'published');
            $updated = $courseModel->findById($courseId);

            try {
                (new Notifier())->courseApproved(
                    (int) $course['tutor_id'],
                    (string) $course['title']
                );
            } catch (\Throwable $ne) {
                log_error('AdminCourseController::apiApprove notification failed', $ne);
            }

            $this->json(true, 'Course approved and published.', [
                'course' => $updated,
                'pending_courses' => $courseModel->countPending(),
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminCourseController::apiApprove failed', $e);
            $this->json(false, 'Could not approve course. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/admin/courses/{id}/reject — pending -> rejected (requires reason 5–255 chars), notifies tutor.
     */
    public function apiReject(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $course = $this->findCourseOrAbort($id);
        if (!$course) {
            return;
        }

        if ((string) ($course['status'] ?? '') !== 'pending') {
            $this->json(false, 'Only pending courses can be rejected.', null, 422);
        }

        $reason = trim((string) ($body['reason'] ?? ($_POST['reason'] ?? '')));
        $reasonLen = mb_strlen($reason);
        if ($reason === '' || $reasonLen < 5 || $reasonLen > 255) {
            $this->json(false, 'Please provide a rejection reason between 5 and 255 characters.', null, 422);
        }

        try {
            $courseModel = new Course();
            $courseId = (int) $course['id'];
            $courseModel->setStatus($courseId, 'rejected', $reason);
            $updated = $courseModel->findById($courseId);

            try {
                (new Notifier())->courseRejected(
                    (int) $course['tutor_id'],
                    (string) $course['title'],
                    $reason
                );
            } catch (\Throwable $ne) {
                log_error('AdminCourseController::apiReject notification failed', $ne);
            }

            $this->json(true, 'Course rejected and tutor notified.', [
                'course' => $updated,
                'pending_courses' => $courseModel->countPending(),
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminCourseController::apiReject failed', $e);
            $this->json(false, 'Could not reject course. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/admin/courses/{id}/unpublish — published -> draft.
     */
    public function apiUnpublish(string $id): void
    {
        $this->requireRole(['admin'], true);
        $this->requireCsrf(true);

        $course = $this->findCourseOrAbort($id);
        if (!$course) {
            return;
        }

        if ((string) ($course['status'] ?? '') !== 'published') {
            $this->json(false, 'Only published courses can be unpublished.', null, 422);
        }

        try {
            $courseModel = new Course();
            $courseId = (int) $course['id'];
            $courseModel->setStatus($courseId, 'draft');
            $updated = $courseModel->findById($courseId);

            $this->json(true, 'Course unpublished and moved to draft.', [
                'course' => $updated,
                'pending_courses' => $courseModel->countPending(),
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminCourseController::apiUnpublish failed', $e);
            $this->json(false, 'Could not unpublish course. Please try again.', null, 500);
        }
    }

    private function findCourseOrAbort(string $id): ?array
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Course not found.', null, 404);
        }

        $course = (new Course())->findById((int) $id);
        if (!$course) {
            $this->json(false, 'Course not found.', null, 404);
        }

        return $course;
    }
}
