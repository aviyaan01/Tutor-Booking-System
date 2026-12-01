<?php
/**
 * TutorCourseController: tutor-only course CRUD, submission for review, unpublishing, and deletion.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Services\FileUploader;

class TutorCourseController extends Controller
{
    /**
     * GET /tutor/courses — list all courses belonging to the logged-in tutor.
     */
    public function index(): void
    {
        $user = $this->requireRole(['tutor'], false);

        try {
            $tutorId = (int) $user['id'];
            $courses = (new Course())->forTutor($tutorId);
            $profile = (new TutorProfile())->findByUserId($tutorId);
            $isVerified = (int) ($profile['verified'] ?? 0) === 1;

            $this->render('tutor/courses/index', [
                'pageTitle' => 'My Courses',
                'courses' => $courses,
                'isVerified' => $isVerified,
            ]);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /tutor/courses/create — render the create course form.
     */
    public function createForm(): void
    {
        $this->requireRole(['tutor'], false);

        try {
            $errors = Session::get('_course_errors', []);
            Session::remove('_course_errors');

            $this->render('tutor/courses/form', [
                'pageTitle' => 'Create Course',
                'isEdit' => false,
                'course' => null,
                'subjects' => (new Subject())->allActive(),
                'errors' => is_array($errors) ? $errors : [],
            ]);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::createForm failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /tutor/courses/create — validate and create a new draft course.
     */
    public function store(): void
    {
        $user = $this->requireRole(['tutor'], false);
        $this->requireCsrf(false);

        $validated = $this->validateCourseInput($_POST);
        if (!empty($validated['errors'])) {
            $this->failForm('tutor/courses/create', $validated['errors'], $validated['old']);
        }

        $thumbnailFilename = null;
        $thumbFile = $_FILES['thumbnail'] ?? null;
        if (is_array($thumbFile) && ($thumbFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploader = new FileUploader($this->courseThumbDir());
            $upload = $uploader->uploadCourseThumbnail($thumbFile);
            if (!$upload['ok']) {
                $this->failForm('tutor/courses/create', ['thumbnail' => $upload['message']], $validated['old']);
            }
            $thumbnailFilename = $upload['filename'];
        }

        try {
            $courseModel = new Course();
            $courseId = $courseModel->create([
                'tutor_id' => (int) $user['id'],
                'subject_id' => $validated['data']['subject_id'],
                'title' => $validated['data']['title'],
                'description' => $validated['data']['description'],
                'thumbnail' => $thumbnailFilename,
                'price' => $validated['data']['price'],
                'status' => 'draft',
            ]);

            flash('success', 'Course created as draft. Add video lessons when you are ready.');
            $this->redirect('tutor/courses/' . $courseId . '/edit');
        } catch (\Throwable $e) {
            if ($thumbnailFilename) {
                (new FileUploader($this->courseThumbDir()))->deleteOldFile($thumbnailFilename);
            }
            log_error('TutorCourseController::store failed', $e);
            flash_old($validated['old']);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('tutor/courses/create');
        }
    }

    /**
     * GET /tutor/courses/{id}/edit — render the edit course form for the owning tutor.
     */
    public function editForm(string $id): void
    {
        $user = $this->requireRole(['tutor'], false);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], false);
        if (!$course) {
            return;
        }

        try {
            $errors = Session::get('_course_errors', []);
            Session::remove('_course_errors');

            $this->render('tutor/courses/form', [
                'pageTitle' => 'Edit Course',
                'isEdit' => true,
                'course' => $course,
                'subjects' => (new Subject())->allActive(),
                'errors' => is_array($errors) ? $errors : [],
            ]);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::editForm failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /tutor/courses/{id}/edit — validate and update an existing course owned by the tutor.
     */
    public function update(string $id): void
    {
        $user = $this->requireRole(['tutor'], false);
        $this->requireCsrf(false);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], false);
        if (!$course) {
            return;
        }

        $courseId = (int) $course['id'];
        $redirectPath = 'tutor/courses/' . $courseId . '/edit';

        $validated = $this->validateCourseInput($_POST);
        if (!empty($validated['errors'])) {
            $this->failForm($redirectPath, $validated['errors'], $validated['old']);
        }

        $updateData = [
            'subject_id' => $validated['data']['subject_id'],
            'title' => $validated['data']['title'],
            'description' => $validated['data']['description'],
            'price' => $validated['data']['price'],
        ];

        $thumbFile = $_FILES['thumbnail'] ?? null;
        if (is_array($thumbFile) && ($thumbFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploader = new FileUploader($this->courseThumbDir());
            $upload = $uploader->uploadCourseThumbnail($thumbFile, $course['thumbnail'] ?? null);
            if (!$upload['ok']) {
                $this->failForm($redirectPath, ['thumbnail' => $upload['message']], $validated['old']);
            }
            $updateData['thumbnail'] = $upload['filename'];
        }

        try {
            (new Course())->update($courseId, $updateData);
            flash('success', 'Course updated successfully.');
            $this->redirect($redirectPath);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::update failed', $e);
            flash_old($validated['old']);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect($redirectPath);
        }
    }

    /**
     * POST /api/courses/{id}/submit — move draft/rejected course to pending review.
     */
    public function apiSubmit(string $id): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        $status = (string) ($course['status'] ?? '');
        if (!in_array($status, ['draft', 'rejected'], true)) {
            $this->json(false, 'Only draft or rejected courses can be submitted for review.', null, 422);
        }

        try {
            $profile = (new TutorProfile())->findByUserId((int) $user['id']);
            if ((int) ($profile['verified'] ?? 0) !== 1) {
                $this->json(
                    false,
                    'Your tutor account must be verified before you can submit a course for review.',
                    null,
                    422
                );
            }

            if ((int) ($course['lesson_count'] ?? 0) < 1) {
                $this->json(
                    false,
                    'Please add at least one video lesson before submitting this course for review.',
                    null,
                    422
                );
            }

            $courseModel = new Course();
            $courseModel->setStatus((int) $course['id'], 'pending');
            $updated = $courseModel->findById((int) $course['id']);

            $this->json(true, 'Course submitted for admin review.', ['course' => $updated], 200);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::apiSubmit failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * POST /api/courses/{id}/unpublish — move a published course back to draft.
     */
    public function apiUnpublish(string $id): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        if ((string) ($course['status'] ?? '') !== 'published') {
            $this->json(false, 'Only published courses can be unpublished.', null, 422);
        }

        try {
            $courseModel = new Course();
            $courseModel->setStatus((int) $course['id'], 'draft');
            $updated = $courseModel->findById((int) $course['id']);

            $this->json(true, 'Course unpublished and moved back to draft.', ['course' => $updated], 200);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::apiUnpublish failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * POST /api/courses/{id}/delete — delete a course and its media files if it has no paid enrollments.
     */
    public function apiDelete(string $id): void
    {
        $user = $this->requireRole(['tutor'], true);
        $this->requireCsrf(true);

        $course = $this->findOwnedCourseOrAbort($id, (int) $user['id'], true);
        if (!$course) {
            return;
        }

        $courseId = (int) $course['id'];

        try {
            if ((new Enrollment())->hasPaidEnrollments($courseId)) {
                $this->json(
                    false,
                    'This course has paid enrollments and cannot be deleted. Please unpublish it instead to hide it from new students.',
                    null,
                    422
                );
            }

            $lessons = (new Lesson())->forCourse($courseId);
            $deleted = (new Course())->delete($courseId);
            if (!$deleted) {
                $this->json(false, 'Course not found.', null, 404);
            }

            // Remove lesson video files from storage/videos/ safely
            $this->deleteCourseVideoFiles($courseId, $lessons);

            // Remove course thumbnail from public/uploads/courses/
            if (!empty($course['thumbnail'])) {
                (new FileUploader($this->courseThumbDir()))->deleteOldFile((string) $course['thumbnail']);
            }

            $this->json(true, 'Course deleted successfully.', ['course_id' => $courseId], 200);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::apiDelete failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * GET /api/tutor/course-stats — return course enrollment & revenue analytics for the logged-in tutor.
     */
    public function apiCourseStats(): void
    {
        $user = $this->requireRole(['tutor'], true);

        try {
            $commission = defined('COMMISSION_PERCENT') ? (float) COMMISSION_PERCENT : 10.0;
            $stats = (new Course())->getTutorCourseStats((int) $user['id'], $commission);
            $this->json(true, 'Course stats loaded.', $stats, 200);
        } catch (\Throwable $e) {
            log_error('TutorCourseController::apiCourseStats failed', $e);
            $this->json(false, 'Could not load course earnings.', null, 500);
        }
    }

    /**
     * Validate course create/edit form input.
     *
     * @return array{data: array<string, mixed>, errors: array<string, string>, old: array<string, mixed>}
     */
    private function validateCourseInput(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $subjectRaw = trim((string) ($input['subject_id'] ?? ''));
        $pricingType = strtolower(trim((string) ($input['pricing_type'] ?? '')));
        $priceRaw = trim((string) ($input['price'] ?? ''));

        $errors = [];

        $titleLen = mb_strlen($title);
        if ($title === '') {
            $errors['title'] = 'Course title is required.';
        } elseif ($titleLen < 5 || $titleLen > 150) {
            $errors['title'] = 'Course title must be between 5 and 150 characters.';
        }

        if ($description !== '' && mb_strlen($description) > 5000) {
            $errors['description'] = 'Description must not exceed 5,000 characters.';
        }

        $subjectId = null;
        if ($subjectRaw !== '') {
            if (!ctype_digit($subjectRaw) || (int) $subjectRaw <= 0) {
                $errors['subject_id'] = 'Please choose a valid subject.';
            } else {
                $validIds = (new Subject())->filterValidActiveIds([(int) $subjectRaw]);
                if (empty($validIds)) {
                    $errors['subject_id'] = 'Selected subject is not available.';
                } else {
                    $subjectId = $validIds[0];
                }
            }
        }

        $maxCoursePrice = defined('MAX_COURSE_PRICE') ? (float) MAX_COURSE_PRICE : 5000.0;
        $price = 0.00;
        if ($pricingType === 'free') {
            $price = 0.00;
        } elseif ($pricingType === 'paid') {
            if ($priceRaw === '' || !is_numeric($priceRaw)) {
                $errors['price'] = 'Please enter a valid price between ' . money(1) . ' and ' . money($maxCoursePrice) . '.';
            } else {
                $numPrice = (float) $priceRaw;
                if ($numPrice <= 0 || $numPrice > $maxCoursePrice) {
                    $errors['price'] = 'Paid course price must be greater than ' . money(0) . ' and at most ' . money($maxCoursePrice) . '.';
                } else {
                    $price = round($numPrice, 2);
                }
            }
        } else {
            // Fallback if pricing_type toggle was omitted: accept numeric 0..MAX_COURSE_PRICE
            if ($priceRaw === '') {
                $price = 0.00;
                $pricingType = 'free';
            } elseif (!is_numeric($priceRaw)) {
                $errors['price'] = 'Price must be a valid number between 0 and ' . number_format($maxCoursePrice, 0) . '.';
                $pricingType = 'paid';
            } else {
                $numPrice = (float) $priceRaw;
                if ($numPrice < 0 || $numPrice > $maxCoursePrice) {
                    $errors['price'] = 'Price must be between ' . money(0) . ' and ' . money($maxCoursePrice) . '.';
                } else {
                    $price = round($numPrice, 2);
                }
                $pricingType = $price > 0 ? 'paid' : 'free';
            }
        }

        return [
            'data' => [
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'subject_id' => $subjectId,
                'price' => $price,
            ],
            'errors' => $errors,
            'old' => [
                'title' => $title,
                'description' => $description,
                'subject_id' => $subjectRaw,
                'pricing_type' => $pricingType === 'paid' ? 'paid' : 'free',
                'price' => $pricingType === 'paid' ? $priceRaw : '0',
            ],
        ];
    }

    /**
     * Load a course by ID and enforce ownership by $tutorId.
     * Aborts with 404/403 HTML or JSON response if missing or unauthorized.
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
                $this->json(false, 'You do not have permission to manage this course.', null, 403);
            }
            http_response_code(403);
            $pageTitle = 'Forbidden';
            require dirname(__DIR__) . '/Views/errors/403.php';
            return null;
        }

        return $course;
    }

    /**
     * Flash validation errors + old input and redirect back to the form.
     */
    private function failForm(string $redirectPath, array $errors, array $old): void
    {
        Session::set('_course_errors', $errors);
        flash_old($old);
        flash('error', reset($errors) ?: 'Please check the form fields and try again.');
        $this->redirect($redirectPath);
    }

    /**
     * Resolve the course thumbnails directory path.
     */
    private function courseThumbDir(): string
    {
        return (string) app_config('course_thumb_dir', dirname(__DIR__, 2) . '/public/uploads/courses');
    }

    /**
     * Safely delete all lesson video files belonging to a deleted course inside VIDEO_PATH.
     */
    private function deleteCourseVideoFiles(int $courseId, array $lessons): void
    {
        $videoRoot = defined('VIDEO_PATH') ? VIDEO_PATH : dirname(__DIR__, 2) . '/storage/videos';
        $realRoot = realpath($videoRoot);
        if ($realRoot === false) {
            return;
        }

        foreach ($lessons as $lesson) {
            $relPath = ltrim(str_replace('\\', '/', (string) ($lesson['video_path'] ?? '')), '/');
            if ($relPath === '' || str_contains($relPath, '..')) {
                continue;
            }
            $candidate = $realRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            $realFile = realpath($candidate);
            if ($realFile !== false && str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR) && is_file($realFile)) {
                @unlink($realFile);
            }
        }

        $courseDir = $realRoot . DIRECTORY_SEPARATOR . $courseId;
        if (is_dir($courseDir)) {
            @rmdir($courseDir); // succeeds only if empty
        }
    }
}
