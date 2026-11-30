<?php
/**
 * TutorLessonController: owner-only lesson management (list, upload, edit, reorder, delete).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\VideoUploader;
use InvalidArgumentException;

class TutorLessonController extends Controller
{
    /**
     * GET /tutor/courses/{id}/lessons — render lesson management page for the course owner.
     */
    public function index(string $id): void
    {
        $user = $this->requireRole(['tutor'], false);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], false);
        if (!$course) {
            return;
        }

        try {
            $lessons = (new Lesson())->forCourse((int) $course['id']);

            $this->render('tutor/courses/lessons', [
                'pageTitle' => 'Manage Lessons — ' . $course['title'],
                'course' => $course,
                'lessons' => $lessons,
            ]);
        } catch (\Throwable $e) {
            log_error('TutorLessonController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /api/courses/{id}/lessons — upload a new MP4 video lesson.
     */
    public function apiStore(string $id): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        if ($this->exceededPostMaxSize()) {
            $this->json(false, 'File is bigger than the server limit.', null, 413);
        }

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        $courseId = (int) $course['id'];
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $isFreePreview = !empty($_POST['is_free_preview']) && $_POST['is_free_preview'] !== '0';

        $titleLen = mb_strlen($title);
        if ($title === '' || $titleLen < 3 || $titleLen > 150) {
            $this->json(false, 'Lesson title must be between 3 and 150 characters.', null, 422);
        }
        if ($description !== '' && mb_strlen($description) > 2000) {
            $this->json(false, 'Lesson description must not exceed 2,000 characters.', null, 422);
        }

        $clientMeta = $this->extractClientVideoMeta($_POST);
        $uploader = new VideoUploader();
        $upload = $uploader->upload($courseId, $_FILES['video'] ?? [], $clientMeta);
        if (!$upload['ok']) {
            $this->json(false, $upload['message'], null, 422);
        }

        try {
            $lessonModel = new Lesson();
            $lessonId = $lessonModel->create([
                'course_id' => $courseId,
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'video_path' => $upload['video_path'],
                'duration_seconds' => $upload['duration_seconds'],
                'width' => $upload['width'],
                'height' => $upload['height'],
                'file_size' => $upload['file_size'],
                'is_free_preview' => $isFreePreview ? 1 : 0,
            ]);

            $lesson = $lessonModel->findById($lessonId);
            $lessonCount = count($lessonModel->forCourse($courseId));

            $this->json(true, 'Lesson uploaded successfully.', [
                'lesson' => $lesson,
                'lesson_count' => $lessonCount,
            ], 201);
        } catch (\Throwable $e) {
            $uploader->deleteFile($upload['video_path']);
            log_error('TutorLessonController::apiStore failed', $e);
            $this->json(false, 'Something went wrong while saving the lesson. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/courses/{id}/lessons/{lessonId}/update — edit lesson metadata, preview flag, or replace video.
     */
    public function apiUpdate(string $id, string $lessonId): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        if ($this->exceededPostMaxSize()) {
            $this->json(false, 'File is bigger than the server limit.', null, 413);
        }

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        $courseId = (int) $course['id'];
        $lesson = $this->findCourseLessonOrAbort($lessonId, $courseId);
        if (!$lesson) {
            return;
        }

        // Accept either JSON body (quick toggle) or multipart/form-data (edit modal with optional video replace)
        $input = $this->parseRequestInput();
        $updateData = [];

        if (array_key_exists('title', $input)) {
            $title = trim((string) $input['title']);
            $titleLen = mb_strlen($title);
            if ($title === '' || $titleLen < 3 || $titleLen > 150) {
                $this->json(false, 'Lesson title must be between 3 and 150 characters.', null, 422);
            }
            $updateData['title'] = $title;
        }

        if (array_key_exists('description', $input)) {
            $description = trim((string) $input['description']);
            if ($description !== '' && mb_strlen($description) > 2000) {
                $this->json(false, 'Lesson description must not exceed 2,000 characters.', null, 422);
            }
            $updateData['description'] = $description !== '' ? $description : null;
        }

        if (array_key_exists('is_free_preview', $input)) {
            $raw = $input['is_free_preview'];
            $updateData['is_free_preview'] = ($raw === true || $raw === 1 || $raw === '1' || $raw === 'true' || $raw === 'on') ? 1 : 0;
        }

        $newVideoPath = null;
        $uploader = new VideoUploader();
        $videoFile = $_FILES['video'] ?? null;
        if (is_array($videoFile) && (int) ($videoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $clientMeta = $this->extractClientVideoMeta($input);
            $upload = $uploader->upload($courseId, $videoFile, $clientMeta, (string) $lesson['video_path']);
            if (!$upload['ok']) {
                $this->json(false, $upload['message'], null, 422);
            }
            $newVideoPath = $upload['video_path'];
            $updateData['video_path'] = $upload['video_path'];
            $updateData['duration_seconds'] = $upload['duration_seconds'];
            $updateData['width'] = $upload['width'];
            $updateData['height'] = $upload['height'];
            $updateData['file_size'] = $upload['file_size'];
        }

        if (empty($updateData)) {
            $this->json(false, 'No changes provided.', null, 422);
        }

        try {
            $lessonModel = new Lesson();
            $lessonModel->update((int) $lesson['id'], $updateData);
            $updated = $lessonModel->findById((int) $lesson['id']);

            $this->json(true, 'Lesson updated successfully.', ['lesson' => $updated], 200);
        } catch (\Throwable $e) {
            if ($newVideoPath) {
                $uploader->deleteFile($newVideoPath);
            }
            log_error('TutorLessonController::apiUpdate failed', $e);
            $this->json(false, 'Something went wrong while updating the lesson. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/courses/{id}/lessons/{lessonId}/delete — delete a lesson and its video file.
     * Blocks deleting the last lesson of a published course.
     */
    public function apiDelete(string $id, string $lessonId): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        $courseId = (int) $course['id'];
        $lesson = $this->findCourseLessonOrAbort($lessonId, $courseId);
        if (!$lesson) {
            return;
        }

        try {
            $lessonModel = new Lesson();
            $existingLessons = $lessonModel->forCourse($courseId);
            if ((string) ($course['status'] ?? '') === 'published' && count($existingLessons) <= 1) {
                $this->json(
                    false,
                    'A published course must have at least one lesson. Unpublish the course first if you want to delete its last lesson.',
                    null,
                    422
                );
            }

            $deletedVideoPath = $lessonModel->delete((int) $lesson['id']);
            if ($deletedVideoPath === null) {
                $this->json(false, 'Lesson not found.', null, 404);
            }

            (new VideoUploader())->deleteFile($deletedVideoPath);

            $remaining = $lessonModel->forCourse($courseId);
            $this->json(true, 'Lesson deleted.', [
                'lesson_id' => (int) $lesson['id'],
                'lesson_count' => count($remaining),
            ], 200);
        } catch (\Throwable $e) {
            log_error('TutorLessonController::apiDelete failed', $e);
            $this->json(false, 'Something went wrong while deleting the lesson. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/courses/{id}/lessons/reorder — persist a new lesson order in a transaction.
     */
    public function apiReorder(string $id): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        $courseId = (int) $course['id'];
        $input = $this->parseRequestInput();
        $orderedIds = $input['lesson_ids'] ?? ($input['ids'] ?? null);

        if (!is_array($orderedIds) || empty($orderedIds)) {
            $this->json(false, 'Please provide the ordered list of lesson IDs.', null, 422);
        }

        try {
            $lessonModel = new Lesson();
            $lessonModel->reorder($courseId, $orderedIds);
            $lessons = $lessonModel->forCourse($courseId);

            $this->json(true, 'Lesson order saved.', ['lessons' => $lessons], 200);
        } catch (InvalidArgumentException $e) {
            $this->json(false, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            log_error('TutorLessonController::apiReorder failed', $e);
            $this->json(false, 'Could not save lesson order. Please try again.', null, 500);
        }
    }

    /**
     * Load a course and enforce ownership by $tutorId.
     */
    private function findOwnedCourseOrAbort(string $id, int $tutorId, bool $isApi): ?array
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            if ($isApi) {
                $this->json(false, 'Course not found.', null, 404);
            }
            http_response_code(404);
            $pageTitle = 'Course Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return null;
        }

        $course = (new Course())->findById((int) $id);
        if (!$course) {
            if ($isApi) {
                $this->json(false, 'Course not found.', null, 404);
            }
            http_response_code(404);
            $pageTitle = 'Course Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return null;
        }

        if ((int) $course['tutor_id'] !== $tutorId) {
            if ($isApi) {
                $this->json(false, 'You do not have permission to manage lessons for this course.', null, 403);
            }
            http_response_code(403);
            $pageTitle = 'Forbidden';
            require dirname(__DIR__) . '/Views/errors/403.php';
            return null;
        }

        return $course;
    }

    /**
     * Load a lesson and verify it belongs to $courseId.
     */
    private function findCourseLessonOrAbort(string $lessonId, int $courseId): ?array
    {
        if (!ctype_digit($lessonId) || (int) $lessonId <= 0) {
            $this->json(false, 'Lesson not found.', null, 404);
        }

        $lesson = (new Lesson())->findById((int) $lessonId);
        if (!$lesson || (int) $lesson['course_id'] !== $courseId) {
            $this->json(false, 'Lesson not found in this course.', null, 404);
        }

        return $lesson;
    }

    /**
     * Detect when PHP discarded multipart/form-urlencoded POST/FILES because the body exceeded post_max_size.
     */
    private function exceededPostMaxSize(): bool
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            return false;
        }
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        return $contentLength > 0 && empty($_POST) && empty($_FILES);
    }

    /**
     * Parse either JSON request body or $_POST form fields.
     */
    private function parseRequestInput(): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            return [];
        }
        return $_POST;
    }

    /**
     * Extract client-reported video dimensions & duration (used only as display/ffprobe-unavailable fallback).
     */
    private function extractClientVideoMeta(array $input): array
    {
        $width = isset($input['width']) && is_numeric($input['width']) ? max(0, (int) $input['width']) : 0;
        $height = isset($input['height']) && is_numeric($input['height']) ? max(0, (int) $input['height']) : 0;
        $duration = isset($input['duration']) && is_numeric($input['duration'])
            ? max(0, (int) round((float) $input['duration']))
            : null;

        return [
            'width' => $width,
            'height' => $height,
            'duration_seconds' => $duration,
        ];
    }
}
