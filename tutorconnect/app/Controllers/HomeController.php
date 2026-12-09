<?php
/**
 * HomeController: renders the public landing page.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Course;
use App\Models\Favorite;
use App\Models\Subject;
use App\Models\TutorProfile;

class HomeController extends Controller
{
    private const STATS_CACHE_TTL = 600; // 10 minutes

    public function index(): void
    {
        $subjects = [];
        $topTutors = [];
        $popularCourses = [];
        $homeStats = [
            'verified_tutors' => 0,
            'completed_sessions' => 0,
            'published_courses' => 0,
            'avg_rating' => 0.0,
        ];

        try {
            $subjects = (new Subject())->allActive();
            $tutorModel = new TutorProfile();
            $topResult = $tutorModel->searchPaginated(['sort' => 'rating'], 1, 3);
            $topTutors = $topResult['items'] ?? [];
            foreach ($topTutors as &$tt) {
                try {
                    $tt['badges'] = $tutorModel->badges((int) ($tt['user_id'] ?? 0));
                } catch (\Throwable $be) {
                    $tt['badges'] = [];
                }
            }
            unset($tt);
            $courseResult = (new Course())->search(['sort' => 'popular'], 1, 3);
            $popularCourses = $courseResult['items'] ?? [];
            $homeStats = $this->getCachedStats();

            $user = auth();
            if ($user && ($user['role'] ?? '') === 'student' && !empty($user['id'])) {
                try {
                    $favModel = new Favorite();
                    $favTutorMap = $favModel->getTargetMapForUser((int) $user['id'], 'tutor');
                    $favCourseMap = $favModel->getTargetMapForUser((int) $user['id'], 'course');
                    foreach ($topTutors as &$ttItem) {
                        $ttItem['is_favorited'] = isset($favTutorMap[(int) ($ttItem['user_id'] ?? 0)]);
                    }
                    unset($ttItem);
                    foreach ($popularCourses as &$pcItem) {
                        $pcItem['is_favorited'] = isset($favCourseMap[(int) ($pcItem['id'] ?? 0)]);
                    }
                    unset($pcItem);
                } catch (\Throwable $fe) {
                    // Ignore if favorites migration is not yet imported
                }
            }
        } catch (\Throwable $e) {
            // Keep landing page usable even before DB is initialized.
            log_error('HomeController::index data fetch skipped', $e);
        }

        $this->render('home/index', [
            'pageTitle' => 'Verified University Tutors & Monthly Plans',
            'metaDescription' => 'Book verified university tutors on 12 or 15 class monthly plans with conflict-free scheduling, direct tutor messaging, and self-paced recorded courses.',
            'ogType' => 'website',
            'ogImage' => asset('img/og-default.png'),
            'subjects' => $subjects,
            'topTutors' => $topTutors,
            'popularCourses' => $popularCourses,
            'homeStats' => $homeStats,
        ]);
    }

    /**
     * Fetch live platform stats with a single cheap prepared query, cached for 10 minutes.
     *
     * @return array{verified_tutors: int, completed_sessions: int, published_courses: int, avg_rating: float}
     */
    private function getCachedStats(): array
    {
        $cacheDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache';
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . 'home_stats.json';
        $now = time();

        if (is_file($cacheFile) && is_readable($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (
                    is_array($decoded)
                    && isset($decoded['expires_at'], $decoded['data'])
                    && (int) $decoded['expires_at'] > $now
                    && is_array($decoded['data'])
                ) {
                    return [
                        'verified_tutors' => (int) ($decoded['data']['verified_tutors'] ?? 0),
                        'completed_sessions' => (int) ($decoded['data']['completed_sessions'] ?? 0),
                        'published_courses' => (int) ($decoded['data']['published_courses'] ?? 0),
                        'avg_rating' => (float) ($decoded['data']['avg_rating'] ?? 0.0),
                    ];
                }
            }
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT
                (SELECT COUNT(*)
                   FROM tutor_profiles tp
                   INNER JOIN users u ON u.id = tp.user_id
                  WHERE tp.verified = 1 AND u.status = 'active') AS verified_tutors,
                (SELECT COUNT(*)
                   FROM bookings
                  WHERE status = 'completed') AS completed_sessions,
                (SELECT COUNT(*)
                   FROM courses
                  WHERE status = 'published') AS published_courses,
                (SELECT ROUND(AVG(tp.avg_rating), 1)
                   FROM tutor_profiles tp
                   INNER JOIN users u ON u.id = tp.user_id
                  WHERE tp.verified = 1 AND u.status = 'active' AND tp.review_count > 0) AS avg_rating"
        );
        $stmt->execute();
        $row = $stmt->fetch() ?: [];

        $stats = [
            'verified_tutors' => (int) ($row['verified_tutors'] ?? 0),
            'completed_sessions' => (int) ($row['completed_sessions'] ?? 0),
            'published_courses' => (int) ($row['published_courses'] ?? 0),
            'avg_rating' => round((float) ($row['avg_rating'] ?? 0.0), 1),
        ];

        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        if (is_dir($cacheDir) && is_writable($cacheDir)) {
            $payload = json_encode([
                'expires_at' => $now + self::STATS_CACHE_TTL,
                'data' => $stats,
            ]);
            if (is_string($payload)) {
                @file_put_contents($cacheFile, $payload, LOCK_EX);
            }
        }

        return $stats;
    }
}
