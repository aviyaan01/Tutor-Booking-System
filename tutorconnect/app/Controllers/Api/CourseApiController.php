<?php
/**
 * Api\CourseApiController: paginated public catalog search for published recorded courses.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Favorite;
use App\Models\LessonProgress;
use App\Services\Notifier;

class CourseApiController extends Controller
{
    public const PER_PAGE = 9;
    public const REVIEWS_PER_PAGE = 5;

    private const ALLOWED_PRICE_TYPES = ['free', 'paid'];
    private const ALLOWED_SORTS = ['newest', 'popular', 'top_rated', 'price_asc', 'price_desc'];

    public function index(): void
    {
        try {
            $filters = self::parseParams($_GET);
            $result = (new Course())->search(
                $filters,
                $filters['page'],
                self::PER_PAGE
            );

            $favMap = [];
            $user = auth();
            if ($user && ($user['role'] ?? '') === 'student' && !empty($user['id'])) {
                try {
                    $favMap = (new Favorite())->getTargetMapForUser((int) $user['id'], 'course');
                } catch (\Throwable $fe) {
                    $favMap = [];
                }
            }

            $result['items'] = array_map(static function (array $item) use ($favMap): array {
                $item['thumbnail_url'] = !empty($item['thumbnail'])
                    ? course_thumb_url((string) $item['thumbnail'])
                    : null;
                $item['is_favorited'] = isset($favMap[(int) ($item['id'] ?? 0)]);
                return $item;
            }, $result['items'] ?? []);

            $this->json(true, 'Courses loaded.', $result, 200);
        } catch (\Throwable $e) {
            log_error('Api\CourseApiController::index failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * GET /api/courses/{id}/reviews?page=1
     */
    public function reviews(string $id): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid course ID.', null, 422);
        }

        try {
            $courseId = (int) $id;
            $course = (new Course())->findById($courseId);
            if (!$course || ($course['status'] ?? '') !== 'published') {
                $this->json(false, 'Course not found.', null, 404);
            }

            $page = 1;
            $rawPage = trim((string) ($_GET['page'] ?? '1'));
            if ($rawPage !== '' && ctype_digit($rawPage)) {
                $page = max(1, min(1000, (int) $rawPage));
            }

            $reviewModel = new CourseReview();
            $reviewsPage = $reviewModel->paginateForCourse($courseId, $page, self::REVIEWS_PER_PAGE);
            $summary = $reviewModel->getSummaryForCourse($courseId);

            $this->json(true, 'Course reviews loaded.', [
                'summary' => $summary,
                'reviews' => $reviewsPage,
            ], 200);
        } catch (\Throwable $e) {
            log_error('Api\CourseApiController::reviews failed', $e);
            $this->json(false, 'Could not load course reviews.', null, 500);
        }
    }

    /**
     * POST /api/courses/{id}/review
     * Only enrolled students with >= 1 completed lesson may review; one review each (can edit).
     * Recomputes courses.rating_avg and courses.rating_count transactionally and notifies tutor on new review.
     */
    public function saveReview(string $id): void
    {
        $this->requireCsrf(true);
        $student = $this->requireRole(['student'], true);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid course ID.', null, 422);
        }

        $courseId = (int) $id;
        $studentId = (int) ($student['id'] ?? 0);

        $rawBody = file_get_contents('php://input');
        $input = json_decode(is_string($rawBody) ? $rawBody : '', true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $rawRating = $input['rating'] ?? null;
        $rating = is_numeric($rawRating) ? (int) $rawRating : 0;
        $comment = isset($input['comment']) ? trim((string) $input['comment']) : '';

        if ($rating < 1 || $rating > 5 || (string) $rating !== trim((string) $rawRating)) {
            $this->json(false, 'Please select a star rating between 1 and 5.', null, 422);
        }

        if (mb_strlen($comment) > CourseReview::MAX_COMMENT_LENGTH) {
            $this->json(false, 'Review comment must not exceed 500 characters.', null, 422);
        }

        try {
            $course = (new Course())->findById($courseId);
            if (!$course || ($course['status'] ?? '') !== 'published') {
                $this->json(false, 'Course not found.', null, 404);
            }

            if (!(new Enrollment())->isEnrolled($studentId, $courseId)) {
                $this->json(false, 'Only enrolled students can review this course.', null, 403);
            }

            $completedIds = (new LessonProgress())->completedLessonIds($studentId, $courseId);
            if (count($completedIds) < 1) {
                $this->json(false, 'Complete at least 1 lesson before reviewing this course.', null, 403);
            }

            $reviewModel = new CourseReview();
            $result = $reviewModel->upsertAndRecalculate(
                $courseId,
                $studentId,
                $rating,
                $comment !== '' ? $comment : null
            );

            // Notify course tutor on a new review
            if (!empty($result['is_new']) && (int) ($course['tutor_id'] ?? 0) > 0) {
                try {
                    $studentName = trim((string) ($student['name'] ?? 'A student'));
                    $courseTitle = trim((string) ($course['title'] ?? 'your course'));
                    (new Notifier())->notify(
                        (int) $course['tutor_id'],
                        "{$studentName} left a {$rating}-star review on \"{$courseTitle}\"."
                    );
                } catch (\Throwable $ne) {
                    log_error('CourseApiController::saveReview tutor notification failed', $ne);
                }
            }

            $reviewsPage = $reviewModel->paginateForCourse($courseId, 1, self::REVIEWS_PER_PAGE);

            $this->json(
                true,
                !empty($result['is_new']) ? 'Thank you! Your review has been published.' : 'Your review has been updated.',
                [
                    'is_new' => (bool) $result['is_new'],
                    'review' => $result['review'],
                    'summary' => $result['summary'],
                    'reviews' => $reviewsPage,
                ],
                200
            );
        } catch (\Throwable $e) {
            log_error('Api\CourseApiController::saveReview failed', $e);
            $this->json(false, 'Could not save your review. Please try again.', null, 500);
        }
    }

    /**
     * Validate and clamp query parameters for GET /api/courses and GET /courses.
     *
     * @param array<string, mixed> $query
     * @return array{
     *   q: string,
     *   subject: ?int,
     *   price_type: string,
     *   min_price: ?float,
     *   max_price: ?float,
     *   sort: string,
     *   page: int
     * }
     */
    public static function parseParams(array $query): array
    {
        $rawQ = trim((string) ($query['q'] ?? ''));
        $q = mb_substr($rawQ, 0, 100);

        $subject = null;
        $rawSubject = trim((string) ($query['subject'] ?? ''));
        if ($rawSubject !== '' && ctype_digit($rawSubject)) {
            $parsed = (int) $rawSubject;
            if ($parsed > 0) {
                $subject = min($parsed, 1000000);
            }
        }

        $rawPriceType = strtolower(trim((string) ($query['price_type'] ?? '')));
        $priceType = in_array($rawPriceType, self::ALLOWED_PRICE_TYPES, true) ? $rawPriceType : '';

        $minPrice = null;
        $rawMin = trim((string) ($query['min_price'] ?? ''));
        if ($rawMin !== '' && is_numeric($rawMin)) {
            $minPrice = max(0.0, min(100000.0, round((float) $rawMin, 2)));
        }

        $maxPrice = null;
        $rawMax = trim((string) ($query['max_price'] ?? ''));
        if ($rawMax !== '' && is_numeric($rawMax)) {
            $maxPrice = max(0.0, min(100000.0, round((float) $rawMax, 2)));
        }

        $rawSort = strtolower(trim((string) ($query['sort'] ?? 'newest')));
        $sort = in_array($rawSort, self::ALLOWED_SORTS, true) ? $rawSort : 'newest';

        $page = 1;
        $rawPage = trim((string) ($query['page'] ?? '1'));
        if ($rawPage !== '' && is_numeric($rawPage)) {
            $page = max(1, min(1000, (int) $rawPage));
        }

        return [
            'q' => $q,
            'subject' => $subject,
            'price_type' => $priceType,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'sort' => $sort,
            'page' => $page,
        ];
    }
}
