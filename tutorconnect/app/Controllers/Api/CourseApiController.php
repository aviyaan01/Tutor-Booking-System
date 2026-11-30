<?php
/**
 * Api\CourseApiController: paginated public catalog search for published recorded courses.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Course;

class CourseApiController extends Controller
{
    public const PER_PAGE = 9;

    private const ALLOWED_PRICE_TYPES = ['free', 'paid'];
    private const ALLOWED_SORTS = ['newest', 'popular', 'price_asc', 'price_desc'];

    public function index(): void
    {
        try {
            $filters = self::parseParams($_GET);
            $result = (new Course())->search(
                $filters,
                $filters['page'],
                self::PER_PAGE
            );

            $result['items'] = array_map(static function (array $item): array {
                $item['thumbnail_url'] = !empty($item['thumbnail'])
                    ? course_thumb_url((string) $item['thumbnail'])
                    : null;
                return $item;
            }, $result['items'] ?? []);

            $this->json(true, 'Courses loaded.', $result, 200);
        } catch (\Throwable $e) {
            log_error('Api\CourseApiController::index failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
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
