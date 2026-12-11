<?php
/**
 * Api\TutorApiController: paginated public tutor search JSON endpoint.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Favorite;
use App\Models\TutorProfile;
use App\Services\AiTutorSearchService;

class TutorApiController extends Controller
{
    public const PER_PAGE = 10;

    private const ALLOWED_MODES = ['online', 'offline', 'both'];
    private const ALLOWED_SORTS = ['rating', 'price_asc', 'price_desc', 'newest'];
    private const ALLOWED_VENUES = ['student_home', 'tutor_place', 'public_place', 'campus'];

    public function index(): void
    {
        try {
            $filters = self::parseParams($_GET);
            $result = (new TutorProfile())->searchPaginated(
                $filters,
                $filters['page'],
                self::PER_PAGE
            );

            $favMap = [];
            $user = auth();
            if ($user && ($user['role'] ?? '') === 'student' && !empty($user['id'])) {
                try {
                    $favMap = (new Favorite())->getTargetMapForUser((int) $user['id'], 'tutor');
                } catch (\Throwable $fe) {
                    $favMap = [];
                }
            }
            if (!empty($result['items']) && is_array($result['items'])) {
                foreach ($result['items'] as &$item) {
                    $item['is_favorited'] = isset($favMap[(int) ($item['user_id'] ?? 0)]);
                }
                unset($item);
            }

            $this->json(true, 'Tutors loaded.', $result, 200);
        } catch (\Throwable $e) {
            log_error('Api\TutorApiController::index failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * POST /api/ai/tutor-search — Natural-language tutor finder (student or guest; CSRF + AiGuard).
     */
    public function aiSearch(): void
    {
        $this->enableJsonFatalHandler('AI search is not available right now.');
        $user = auth();
        if ($user !== null && ($user['role'] ?? '') !== 'student') {
            $this->json(false, 'Only students or guests can use AI tutor search.', null, 403);
        }

        $body = $this->jsonBody();
        $rawQuery = (string) ($body['query'] ?? ($_POST['query'] ?? ''));
        $overrides = isset($body['filters']) && is_array($body['filters']) ? $body['filters'] : null;

        $cleanQuery = trim($rawQuery);
        if ($overrides === null && $cleanQuery === '') {
            $this->json(false, 'Please describe what you need (up to 500 characters).', null, 422);
        }

        try {
            $service = new AiTutorSearchService();
            $result = $service->search(
                $rawQuery,
                $user !== null ? (int) $user['id'] : null,
                (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                $overrides,
                true,
                $user
            );

            $message = !empty($result['fallback_message'])
                ? (string) $result['fallback_message']
                : 'Tutors matched.';

            $this->json(true, $message, $result, 200);
        } catch (\Throwable $e) {
            log_error('Api\TutorApiController::aiSearch failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * Validate and clamp all query parameters for GET /api/tutors.
     *
     * @param array<string, mixed> $query
     * @return array{
     *   q: string,
     *   subject: ?int,
     *   min_rating: ?float,
     *   max_price: ?float,
     *   mode: string,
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
            $parsedSubject = (int) $rawSubject;
            if ($parsedSubject > 0) {
                $subject = min($parsedSubject, 1000000);
            }
        }

        $minRating = null;
        $rawMinRating = trim((string) ($query['min_rating'] ?? ''));
        if ($rawMinRating !== '' && is_numeric($rawMinRating)) {
            $minRating = max(0.0, min(5.0, round((float) $rawMinRating, 2)));
        }

        $maxMonthlyPrice = null;
        $rawMaxMonthly = trim((string) ($query['max_monthly_price'] ?? ($query['max_price'] ?? '')));
        if ($rawMaxMonthly !== '' && is_numeric($rawMaxMonthly)) {
            $maxMonthlyPrice = max(0.0, min(100000.0, round((float) $rawMaxMonthly, 2)));
        }

        $rawMode = strtolower(trim((string) ($query['mode'] ?? '')));
        $mode = in_array($rawMode, self::ALLOWED_MODES, true) ? $rawMode : '';

        $rawSort = strtolower(trim((string) ($query['sort'] ?? 'rating')));
        $sort = in_array($rawSort, self::ALLOWED_SORTS, true) ? $rawSort : 'rating';

        $page = 1;
        $rawPage = trim((string) ($query['page'] ?? '1'));
        if ($rawPage !== '' && is_numeric($rawPage)) {
            $page = max(1, min(1000, (int) $rawPage));
        }

        $area = null;
        $rawArea = trim((string) ($query['area'] ?? ''));
        if ($rawArea !== '' && ctype_digit($rawArea)) {
            $parsedArea = (int) $rawArea;
            if ($parsedArea > 0) {
                $area = min($parsedArea, 10000000);
            }
        }

        $district = null;
        $rawDistrict = trim((string) ($query['district'] ?? ''));
        if ($rawDistrict !== '' && ctype_digit($rawDistrict)) {
            $parsedDistrict = (int) $rawDistrict;
            if ($parsedDistrict > 0) {
                $district = min($parsedDistrict, 10000000);
            }
        }

        $rawVenue = strtolower(trim((string) ($query['venue'] ?? '')));
        $venue = in_array($rawVenue, self::ALLOWED_VENUES, true) ? $rawVenue : '';

        return [
            'q' => $q,
            'subject' => $subject,
            'min_rating' => $minRating,
            'max_monthly_price' => $maxMonthlyPrice,
            'max_price' => $maxMonthlyPrice,
            'mode' => $mode,
            'sort' => $sort,
            'page' => $page,
            'area' => $area,
            'district' => $district,
            'venue' => $venue,
        ];
    }
}
