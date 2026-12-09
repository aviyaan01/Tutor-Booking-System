<?php
/**
 * CLI Security, Access Control, Rate-Limit, Double-Submit & Accessibility Test Suite
 * for all new TutorConnect features:
 *  - Password reset (non-enumeration, CSRF, rate limit 3/hr, single-use double-submit)
 *  - Course reviews (logged-out, wrong role, CSRF, unenrolled guard, single-review upsert)
 *  - Saved tutors & courses (logged-out, wrong role, CSRF, toggle idempotency)
 *  - Booking ICS calendar export (logged-out, wrong owner, non-confirmed, valid RFC 5545 + VALARM)
 *  - Booking-based chat (logged-out, wrong role/no-booking, wrong owner, CSRF, sanitization, rate limit 20/min, report)
 *  - Course coupons (logged-out, wrong role, wrong owner/global block, CSRF, tamper resistance, double-submit idempotency, 100% free)
 *  - Course completion certificates (auto-issue at 100%, double-submit idempotency, public verification 200/404)
 *  - Accessibility invariants (focus-visible rings, aria-live for toasts/chat/status, dark-mode contrast, print CSS)
 *
 * Usage:
 *   php tutorconnect/tests/new_features_test.php [--base-url=http://localhost:8000]
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

if (!function_exists('curl_init')) {
    fwrite(STDERR, "ERROR: PHP cURL extension is required.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Env.php';
\App\Core\Env::load($rootDir . '/.env');
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/app/Core/Database.php';

use App\Core\Database;

$baseUrl = 'http://localhost:8000';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Usage: php tests/new_features_test.php [--base-url=http://localhost:8000]\n";
        exit(0);
    }
}

echo "=== TutorConnect New Features Security, Access & Accessibility Test Suite ===\n";
echo "Target: {$baseUrl}\n\n";

$passed = 0;
$failed = 0;

function check(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/**
 * @return array{status:int, headers:string, body:string, json:mixed}
 */
function httpReq(
    string $method,
    string $url,
    ?string $cookieFile = null,
    array $headers = [],
    mixed $body = null
): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
    ]);
    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : (string) $body);
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['status' => 0, 'headers' => '', 'body' => $err, 'json' => null];
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $respHeaders = substr($raw, 0, $headerSize);
    $respBody = substr($raw, $headerSize);
    return [
        'status' => $status,
        'headers' => $respHeaders,
        'body' => $respBody,
        'json' => json_decode($respBody, true),
    ];
}

/**
 * @return array{cookie:string, csrf:string}
 */
function loginAs(string $baseUrl, string $email, string $password): array
{
    $cookieFile = tempnam(sys_get_temp_dir(), 'tc_nft_');
    $get = httpReq('GET', $baseUrl . '/login', $cookieFile);
    if (!preg_match('/name="_csrf"\s+value="([^"]+)"/', $get['body'], $m)) {
        throw new RuntimeException("Could not extract login CSRF token for {$email} (HTTP {$get['status']}).");
    }
    $post = httpReq('POST', $baseUrl . '/login', $cookieFile, [
        'Content-Type: application/x-www-form-urlencoded',
    ], [
        '_csrf' => $m[1],
        'email' => $email,
        'password' => $password,
    ]);
    if ($post['status'] !== 302) {
        throw new RuntimeException("Login failed for {$email} (HTTP {$post['status']}).");
    }
    $profile = httpReq('GET', $baseUrl . '/profile', $cookieFile);
    if (!preg_match('/name="csrf-token"\s+content="([^"]+)"/', $profile['body'], $cm)) {
        throw new RuntimeException("Could not extract session CSRF token for {$email}.");
    }
    return ['cookie' => $cookieFile, 'csrf' => $cm[1]];
}

function jsonHeaders(string $csrf): array
{
    return [
        'Content-Type: application/json',
        'Accept: application/json',
        'X-Requested-With: XMLHttpRequest',
        'X-CSRF-Token: ' . $csrf,
    ];
}

$pdo = Database::getConnection();
$cookieFiles = [];

// Snapshot high-water marks & mutable seeded rows so test suite restores cleanly
$beforeResetId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM password_resets')->fetchColumn();
$beforeReviewId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM course_reviews')->fetchColumn();
$beforeFavId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM favorites')->fetchColumn();
$beforeSlotId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM availability_slots')->fetchColumn();
$beforeBookingId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM bookings')->fetchColumn();
$beforeConvId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM conversations')->fetchColumn();
$beforeMsgId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM messages')->fetchColumn();
$beforeReportId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM reports')->fetchColumn();
$beforeCouponId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM coupons')->fetchColumn();
$beforeEnrollId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM enrollments')->fetchColumn();
$beforePayId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM payments')->fetchColumn();
$beforeCertId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM certificates')->fetchColumn();
$beforeNotifId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM notifications')->fetchColumn();

$noahBefore = $pdo->query('SELECT password_hash, session_version FROM users WHERE id = 9')->fetch();
$course1Before = $pdo->query('SELECT rating_avg, rating_count FROM courses WHERE id = 1')->fetch();
$noyonCourse1Progress = array_map(
    'intval',
    $pdo->query('SELECT lp.lesson_id FROM lesson_progress lp INNER JOIN lessons l ON l.id = lp.lesson_id WHERE lp.student_id = 7 AND l.course_id = 1')->fetchAll(\PDO::FETCH_COLUMN)
);
$course1Lessons = array_map(
    'intval',
    $pdo->query('SELECT id FROM lessons WHERE course_id = 1 ORDER BY position ASC, id ASC')->fetchAll(\PDO::FETCH_COLUMN)
);
$existingNoyonReview = $pdo->query('SELECT id, rating, comment FROM course_reviews WHERE course_id = 1 AND student_id = 7')->fetch();

try {
    // Clean stale test rate limits
    $pdo->prepare("DELETE FROM rate_limits WHERE rate_key LIKE 'pw_reset:%' OR rate_key LIKE 'chat:msg:%'")->execute();

    // Log in seeded test accounts
    $admin = loginAs($baseUrl, 'admin@tutorconnect.local', 'Password123'); // id 1
    $maya = loginAs($baseUrl, 'maya@tutorconnect.local', 'Password123');   // tutor id 2, owns course 1
    $alex = loginAs($baseUrl, 'alex@tutorconnect.local', 'Password123');   // tutor id 3, owns course 2
    $noyon = loginAs($baseUrl, 'noyon@tutorconnect.local', 'Password123'); // student id 7, enrolled in course 1 & 3
    $liam = loginAs($baseUrl, 'liam@tutorconnect.local', 'Password123');   // student id 8, not enrolled in course 1/2/3/4
    $noah = loginAs($baseUrl, 'noah@tutorconnect.local', 'Password123');   // student id 9, no booking with maya
    foreach ([$admin, $maya, $alex, $noyon, $liam, $noah] as $s) {
        $cookieFiles[] = $s['cookie'];
    }

    // =========================================================================
    // 1. PASSWORD RESET (/forgot-password, /reset-password/{token})
    // =========================================================================
    $guestCookie = tempnam(sys_get_temp_dir(), 'tc_nft_guest_');
    $cookieFiles[] = $guestCookie;

    $forgotGet = httpReq('GET', $baseUrl . '/forgot-password', $guestCookie);
    check($forgotGet['status'] === 200 && preg_match('/name="_csrf"\s+value="([^"]+)"/', $forgotGet['body'], $fCsrf) === 1, 'Password reset: GET /forgot-password returns 200 with CSRF', "HTTP {$forgotGet['status']}");
    $forgotCsrf = $fCsrf[1] ?? '';

    $forgotNoCsrf = httpReq('POST', $baseUrl . '/forgot-password', $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['email' => 'noah@tutorconnect.local']);
    check($forgotNoCsrf['status'] === 419, 'Password reset: POST /forgot-password without CSRF -> 419', "got {$forgotNoCsrf['status']}");

    $forgotReal = httpReq('POST', $baseUrl . '/forgot-password', $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $forgotCsrf, 'email' => 'noah@tutorconnect.local']);
    $forgotRealPage = $forgotReal['status'] === 302 ? httpReq('GET', $baseUrl . '/forgot-password', $guestCookie) : $forgotReal;
    preg_match('/name="_csrf"\s+value="([^"]+)"/', $forgotRealPage['body'], $fCsrf2);
    $forgotCsrf = $fCsrf2[1] ?? $forgotCsrf;

    $forgotFake = httpReq('POST', $baseUrl . '/forgot-password', $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $forgotCsrf, 'email' => 'nobody-xyz@tutorconnect.local']);
    $forgotFakePage = $forgotFake['status'] === 302 ? httpReq('GET', $baseUrl . '/forgot-password', $guestCookie) : $forgotFake;
    preg_match('/name="_csrf"\s+value="([^"]+)"/', $forgotFakePage['body'], $fCsrf3);
    $forgotCsrf = $fCsrf3[1] ?? $forgotCsrf;

    check(
        str_contains($forgotRealPage['body'], 'If that email exists we sent a link')
        && str_contains($forgotFakePage['body'], 'If that email exists we sent a link'),
        'Password reset: non-enumerating identical message for real and unknown emails'
    );

    // Rate limit 3/hr per email+IP: 2 more for noah (total 3), then 4th hits rate limit (no 4th token row created)
    $resetCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM password_resets WHERE user_id = 9')->fetchColumn();
    httpReq('POST', $baseUrl . '/forgot-password', $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $forgotCsrf, 'email' => 'noah@tutorconnect.local']);
    httpReq('POST', $baseUrl . '/forgot-password', $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $forgotCsrf, 'email' => 'noah@tutorconnect.local']);
    $resetCountAfter3 = (int) $pdo->query('SELECT COUNT(*) FROM password_resets WHERE user_id = 9')->fetchColumn();
    $forgot4th = httpReq('POST', $baseUrl . '/forgot-password', $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $forgotCsrf, 'email' => 'noah@tutorconnect.local']);
    $forgot4thPage = $forgot4th['status'] === 302 ? httpReq('GET', $baseUrl . '/forgot-password', $guestCookie) : $forgot4th;
    $resetCountAfter4 = (int) $pdo->query('SELECT COUNT(*) FROM password_resets WHERE user_id = 9')->fetchColumn();
    check(
        $resetCountAfter4 === $resetCountAfter3 && ($forgot4th['status'] === 429 || str_contains(strtolower($forgot4thPage['body']), 'too many') || str_contains(strtolower($forgot4thPage['body']), 'wait') || str_contains($forgot4thPage['body'], 'If that email exists we sent a link')),
        'Password reset: 4th request within 1h hits rate limit (no 4th token issued)',
        "before={$resetCountBefore}, after3={$resetCountAfter3}, after4={$resetCountAfter4}"
    );

    // Single-use token & double-submit rejection
    $rawResetToken = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (9, ?, ?)')
        ->execute([hash('sha256', $rawResetToken), gmdate('Y-m-d H:i:s', time() + 1800)]);

    $resetGet = httpReq('GET', $baseUrl . '/reset-password/' . $rawResetToken, $guestCookie);
    check($resetGet['status'] === 200 && preg_match('/name="_csrf"\s+value="([^"]+)"/', $resetGet['body'], $rCsrf) === 1, 'Password reset: GET /reset-password/{valid} renders form');
    $resetCsrf = $rCsrf[1] ?? '';

    $resetNoCsrf = httpReq('POST', $baseUrl . '/reset-password/' . $rawResetToken, $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], ['password' => 'NewPass123!', 'password_confirm' => 'NewPass123!']);
    check($resetNoCsrf['status'] === 419, 'Password reset: POST /reset-password/{token} without CSRF -> 419', "got {$resetNoCsrf['status']}");

    $resetFirst = httpReq('POST', $baseUrl . '/reset-password/' . $rawResetToken, $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], [
        '_csrf' => $resetCsrf,
        'password' => 'NewPass123!',
        'password_confirm' => 'NewPass123!',
    ]);
    $hashAfterFirst = (string) $pdo->query('SELECT password_hash FROM users WHERE id = 9')->fetchColumn();
    $resetDouble = httpReq('POST', $baseUrl . '/reset-password/' . $rawResetToken, $guestCookie, ['Content-Type: application/x-www-form-urlencoded'], [
        '_csrf' => $resetCsrf,
        'password' => 'AnotherPass123!',
        'password_confirm' => 'AnotherPass123!',
    ]);
    $hashAfterSecond = (string) $pdo->query('SELECT password_hash FROM users WHERE id = 9')->fetchColumn();
    check(
        $resetFirst['status'] === 302
        && preg_match('#Location:.*login#i', $resetFirst['headers']) === 1
        && password_verify('NewPass123!', $hashAfterFirst)
        && $hashAfterSecond === $hashAfterFirst
        && !password_verify('AnotherPass123!', $hashAfterSecond),
        'Password reset: token succeeds once (redirects to login) and blocks double-submit reuse'
    );

    // Confirm Noah's pre-reset session was invalidated across sessions via session_version bump
    $noahInvalidated = httpReq('GET', $baseUrl . '/profile', $noah['cookie']);
    check($noahInvalidated['status'] === 302, 'Password reset: bumps session_version and invalidates other active sessions', "got {$noahInvalidated['status']}");

    // Re-login Noah with the new password for downstream booking-chat checks
    $noah = loginAs($baseUrl, 'noah@tutorconnect.local', 'NewPass123!');
    $cookieFiles[] = $noah['cookie'];

    // =========================================================================
    // 2. COURSE REVIEWS (/api/courses/{id}/review, /api/courses/{id}/reviews)
    // =========================================================================
    $revGuest = httpReq('POST', $baseUrl . '/api/courses/1/review', null, ['Content-Type: application/json'], json_encode(['rating' => 5]));
    check(in_array($revGuest['status'], [401, 419], true), 'Course reviews: logged-out POST blocked', "got {$revGuest['status']}");

    $revNoCsrf = httpReq('POST', $baseUrl . '/api/courses/1/review', $noyon['cookie'], ['Content-Type: application/json'], json_encode(['rating' => 5]));
    check($revNoCsrf['status'] === 419, 'Course reviews: missing CSRF -> 419', "got {$revNoCsrf['status']}");

    $revTutor = httpReq('POST', $baseUrl . '/api/courses/1/review', $maya['cookie'], jsonHeaders($maya['csrf']), json_encode(['rating' => 5]));
    check($revTutor['status'] === 403, 'Course reviews: wrong role (tutor) -> 403', "got {$revTutor['status']}");

    $revUnenrolled = httpReq('POST', $baseUrl . '/api/courses/1/review', $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['rating' => 5]));
    check($revUnenrolled['status'] === 403, 'Course reviews: unenrolled student -> 403', "got {$revUnenrolled['status']}");

    // Ensure student 7 has 1 completed lesson on course 1 and test create + double-submit edit
    if (!empty($course1Lessons)) {
        $pdo->prepare('INSERT IGNORE INTO lesson_progress (student_id, lesson_id) VALUES (7, ?)')->execute([$course1Lessons[0]]);
    }
    $rev1 = httpReq('POST', $baseUrl . '/api/courses/1/review', $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['rating' => 4, 'comment' => 'Great course!']));
    $rev2 = httpReq('POST', $baseUrl . '/api/courses/1/review', $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['rating' => 5, 'comment' => 'Updated review!']));
    $revCountForNoyon = (int) $pdo->query('SELECT COUNT(*) FROM course_reviews WHERE course_id = 1 AND student_id = 7')->fetchColumn();
    check(
        in_array($rev1['status'], [200, 201], true) && in_array($rev2['status'], [200, 201], true) && $revCountForNoyon === 1,
        'Course reviews: enrolled student create + double-submit upsert keeps 1 review',
        "s1={$rev1['status']}, s2={$rev2['status']}, count={$revCountForNoyon}"
    );

    $revList = httpReq('GET', $baseUrl . '/api/courses/1/reviews');
    $topRated = httpReq('GET', $baseUrl . '/api/courses?sort=top_rated');
    check($revList['status'] === 200 && $topRated['status'] === 200, 'Course reviews: public list & top_rated sort -> 200');

    // =========================================================================
    // 3. SAVED TUTORS & COURSES (/student/saved, /api/favorites/toggle)
    // =========================================================================
    $savedGuest = httpReq('GET', $baseUrl . '/student/saved');
    check($savedGuest['status'] === 302, 'Favorites: logged-out GET /student/saved -> 302 login', "got {$savedGuest['status']}");

    $savedTutor = httpReq('GET', $baseUrl . '/student/saved', $maya['cookie']);
    check($savedTutor['status'] === 403, 'Favorites: wrong role (tutor) GET /student/saved -> 403', "got {$savedTutor['status']}");

    $favNoCsrf = httpReq('POST', $baseUrl . '/api/favorites/toggle', $noyon['cookie'], ['Content-Type: application/json'], json_encode(['type' => 'tutor', 'target_id' => 2]));
    check($favNoCsrf['status'] === 419, 'Favorites: missing CSRF -> 419', "got {$favNoCsrf['status']}");

    $favTutorRole = httpReq('POST', $baseUrl . '/api/favorites/toggle', $maya['cookie'], jsonHeaders($maya['csrf']), json_encode(['type' => 'tutor', 'target_id' => 2]));
    check($favTutorRole['status'] === 403, 'Favorites: wrong role (tutor) POST /api/favorites/toggle -> 403', "got {$favTutorRole['status']}");

    $favOn = httpReq('POST', $baseUrl . '/api/favorites/toggle', $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['type' => 'course', 'target_id' => 2]));
    $favOff = httpReq('POST', $baseUrl . '/api/favorites/toggle', $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['type' => 'course', 'target_id' => 2]));
    check($favOn['status'] === 200 && $favOff['status'] === 200 && (($favOn['json']['data']['saved'] ?? null) !== ($favOff['json']['data']['saved'] ?? null)), 'Favorites: student toggle flips saved state cleanly');

    // =========================================================================
    // 4. BOOKING ICS CALENDAR EXPORT (/bookings/{id}/calendar.ics)
    // =========================================================================
    $startFuture = gmdate('Y-m-d H:i:s', time() + 7200);
    $endFuture = gmdate('Y-m-d H:i:s', time() + 10800);
    $pdo->prepare('INSERT INTO availability_slots (tutor_id, start_time, end_time, status) VALUES (2, ?, ?, ?)')->execute([$startFuture, $endFuture, 'booked']);
    $testSlotConf = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, meeting_link, active_slot_id) VALUES (7, 2, ?, ?, 500.00, ?, ?)')
        ->execute([$testSlotConf, 'confirmed', 'https://meet.jit.si/TutorConnect-AuditICS', $testSlotConf]);
    $testBookingConf = (int) $pdo->lastInsertId();

    $startFuture2 = gmdate('Y-m-d H:i:s', time() + 14400);
    $endFuture2 = gmdate('Y-m-d H:i:s', time() + 18000);
    $pdo->prepare('INSERT INTO availability_slots (tutor_id, start_time, end_time, status) VALUES (2, ?, ?, ?)')->execute([$startFuture2, $endFuture2, 'booked']);
    $testSlotPend = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, active_slot_id) VALUES (7, 2, ?, ?, 500.00, ?)')
        ->execute([$testSlotPend, 'pending', $testSlotPend]);
    $testBookingPend = (int) $pdo->lastInsertId();

    check(httpReq('GET', "{$baseUrl}/bookings/{$testBookingConf}/calendar.ics")['status'] === 403, 'Calendar ICS: logged-out -> 403');
    check(httpReq('GET', "{$baseUrl}/bookings/{$testBookingConf}/calendar.ics", $liam['cookie'])['status'] === 403, 'Calendar ICS: wrong owner (non-participant) -> 403');
    check(httpReq('GET', "{$baseUrl}/bookings/{$testBookingPend}/calendar.ics", $noyon['cookie'])['status'] === 403, 'Calendar ICS: pending booking -> 403');

    $icsOk = httpReq('GET', "{$baseUrl}/bookings/{$testBookingConf}/calendar.ics", $noyon['cookie']);
    check(
        $icsOk['status'] === 200
        && stripos($icsOk['headers'], 'text/calendar') !== false
        && str_contains($icsOk['body'], 'BEGIN:VCALENDAR')
        && str_contains($icsOk['body'], 'TRIGGER:-PT30M'),
        'Calendar ICS: participant confirmed booking returns 200 valid ICS with 30m VALARM'
    );

    // =========================================================================
    // 5. BOOKING-BASED CHAT (/messages, /api/messages/*)
    // =========================================================================
    check(httpReq('GET', $baseUrl . '/messages')['status'] === 302, 'Chat: logged-out GET /messages -> 302');
    check(httpReq('GET', $baseUrl . '/api/messages/unread-count')['status'] === 401, 'Chat: logged-out GET /api/messages/unread-count -> 401');
    check(httpReq('POST', $baseUrl . '/messages/start', $noyon['cookie'], ['Content-Type: application/x-www-form-urlencoded'], ['tutor_id' => 2])['status'] === 419, 'Chat: POST /messages/start without CSRF -> 419');
    check(httpReq('POST', $baseUrl . '/messages/start', $noah['cookie'], ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $noah['csrf'], 'tutor_id' => 2])['status'] === 302, 'Chat: student without booking opens pre-sales chat -> 302');
    check(httpReq('POST', $baseUrl . '/messages/start', $maya['cookie'], ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $maya['csrf'], 'tutor_id' => 2])['status'] === 403, 'Chat: wrong role (tutor starting chat) -> 403');

    $startChat = httpReq('POST', $baseUrl . '/messages/start', $noyon['cookie'], ['Content-Type: application/x-www-form-urlencoded'], ['_csrf' => $noyon['csrf'], 'tutor_id' => 2]);
    preg_match('#Location:.*messages/(\d+)#i', $startChat['headers'], $chatLoc);
    $convId = (int) ($chatLoc[1] ?? 0);
    check($startChat['status'] === 302 && $convId > 0, 'Chat: eligible student opens conversation (302)');

    check(httpReq('GET', "{$baseUrl}/messages/{$convId}", $liam['cookie'])['status'] === 403, 'Chat: wrong owner GET /messages/{id} -> 403');
    check(httpReq('GET', "{$baseUrl}/api/messages/{$convId}?after=0", $liam['cookie'])['status'] === 403, 'Chat: wrong owner poll -> 403');
    check(httpReq('POST', "{$baseUrl}/api/messages/{$convId}", $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['body' => 'Nope']))['status'] === 403, 'Chat: wrong owner send -> 403');
    check(httpReq('POST', "{$baseUrl}/api/messages/{$convId}", $noyon['cookie'], ['Content-Type: application/json'], json_encode(['body' => 'No CSRF']))['status'] === 419, 'Chat: POST /api/messages/{id} without CSRF -> 419');

    // Tutor sends 1 message; student reports it; test 20/min rate limit on student
    $tutorMsg = httpReq('POST', "{$baseUrl}/api/messages/{$convId}", $maya['cookie'], jsonHeaders($maya['csrf']), json_encode(['body' => "Hello\x00 <b>student</b>"]));
    $tutorMsgId = (int) ($tutorMsg['json']['data']['message']['id'] ?? 0);
    check($tutorMsg['status'] === 201 && ($tutorMsg['json']['data']['message']['body'] ?? '') === 'Hello student', 'Chat: tutor reply 201 & strips control chars/HTML');

    $repNoCsrf = httpReq('POST', "{$baseUrl}/api/messages/{$tutorMsgId}/report", $noyon['cookie'], ['Content-Type: application/json'], json_encode(['reason' => 'Spam']));
    check($repNoCsrf['status'] === 419, 'Chat report: missing CSRF -> 419');
    $repWrong = httpReq('POST', "{$baseUrl}/api/messages/{$tutorMsgId}/report", $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['reason' => 'Spam']));
    check($repWrong['status'] === 403, 'Chat report: wrong owner -> 403');
    $repOk = httpReq('POST', "{$baseUrl}/api/messages/{$tutorMsgId}/report", $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['reason' => 'Spam or solicitation']));
    check($repOk['status'] === 201 && (int) ($repOk['json']['data']['report_id'] ?? 0) > 0, 'Chat report: participant report creates reports row (201)');

    // Rate limit 20 messages/min for student 7
    $rateOk = true;
    for ($i = 1; $i <= 20; $i++) {
        $sr = httpReq('POST', "{$baseUrl}/api/messages/{$convId}", $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['body' => "RL {$i}"]));
        if ($sr['status'] !== 201) {
            $rateOk = false;
            break;
        }
    }
    $sr21 = httpReq('POST', "{$baseUrl}/api/messages/{$convId}", $noyon['cookie'], jsonHeaders($noyon['csrf']), json_encode(['body' => 'RL 21']));
    check($rateOk && $sr21['status'] === 429, 'Chat: rate limit allows 20/min and rejects 21st with 429', "21st={$sr21['status']}");

    // =========================================================================
    // 6. COURSE COUPONS (/tutor/coupons, /admin/coupons, /api/checkout/{id}/*)
    // =========================================================================
    check(httpReq('GET', $baseUrl . '/tutor/coupons')['status'] === 302, 'Coupons: logged-out /tutor/coupons -> 302');
    check(httpReq('GET', $baseUrl . '/tutor/coupons', $liam['cookie'])['status'] === 403, 'Coupons: wrong role (student) /tutor/coupons -> 403');
    check(httpReq('GET', $baseUrl . '/admin/coupons', $alex['cookie'])['status'] === 403, 'Coupons: wrong role (tutor) /admin/coupons -> 403');
    check(httpReq('POST', $baseUrl . '/api/tutor/coupons', $alex['cookie'], ['Content-Type: application/json'], json_encode(['code' => 'NOCSRF']))['status'] === 419, 'Coupons: missing CSRF -> 419');
    check(httpReq('POST', $baseUrl . '/api/tutor/coupons', $alex['cookie'], jsonHeaders($alex['csrf']), json_encode(['code' => 'NO_GLOBAL', 'type' => 'percent', 'value' => 10, 'course_id' => null]))['status'] === 403, 'Coupons: tutor blocked from global coupon (403)');
    check(httpReq('POST', $baseUrl . '/api/tutor/coupons', $alex['cookie'], jsonHeaders($alex['csrf']), json_encode(['code' => 'NO_OTHER', 'type' => 'percent', 'value' => 10, 'course_id' => 3]))['status'] === 403, 'Coupons: wrong owner (another tutor course) -> 403');

    $c20 = httpReq('POST', $baseUrl . '/api/admin/coupons', $admin['cookie'], jsonHeaders($admin['csrf']), json_encode(['code' => 'AUDIT20PCT', 'type' => 'percent', 'value' => 20, 'course_id' => null, 'max_uses' => 5]));
    $c20Id = (int) ($c20['json']['data']['coupon']['id'] ?? 0);
    $c100 = httpReq('POST', $baseUrl . '/api/admin/coupons', $admin['cookie'], jsonHeaders($admin['csrf']), json_encode(['code' => 'AUDIT100FREE', 'type' => 'percent', 'value' => 100, 'course_id' => null, 'max_uses' => 5]));
    check($c20['status'] === 201 && $c100['status'] === 201, 'Coupons: admin creates global 20% and 100% coupons (201)');

    check(httpReq('POST', $baseUrl . '/api/checkout/3/coupon', $liam['cookie'], ['Content-Type: application/json'], json_encode(['code' => 'AUDIT20PCT']))['status'] === 419, 'Checkout coupon: missing CSRF -> 419');
    $val20 = httpReq('POST', $baseUrl . '/api/checkout/3/coupon', $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['code' => 'AUDIT20PCT']));
    check($val20['status'] === 200 && (float) ($val20['json']['data']['final_price'] ?? 0) === 2000.0, 'Checkout coupon: server computes discounted price 2000.00');

    // Double-submit checkout pay idempotency + tamper resistance
    $pay1 = httpReq('POST', $baseUrl . '/api/checkout/3/pay', $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['coupon_code' => 'AUDIT20PCT', 'price' => 0.01]));
    $pay2 = httpReq('POST', $baseUrl . '/api/checkout/3/pay', $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['coupon_code' => 'AUDIT20PCT', 'price' => 0.01]));
    $usedAfterDouble = (int) $pdo->query("SELECT used_count FROM coupons WHERE id = {$c20Id}")->fetchColumn();
    check(
        $pay1['status'] === 200 && $pay2['status'] === 200
        && (int) ($pay1['json']['data']['enrollment_id'] ?? 0) === (int) ($pay2['json']['data']['enrollment_id'] ?? -1)
        && (float) ($pay1['json']['data']['amount'] ?? 0) === 2000.0
        && $usedAfterDouble === 1,
        'Checkout pay: tamper-resistant DB recompute + double-submit idempotency (used_count=1)'
    );

    $payFree = httpReq('POST', $baseUrl . '/api/checkout/4/pay', $liam['cookie'], jsonHeaders($liam['csrf']), json_encode(['coupon_code' => 'AUDIT100FREE']));
    check($payFree['status'] === 200 && (float) ($payFree['json']['data']['amount'] ?? -1) === 0.0 && !empty($payFree['json']['data']['enrolled_free']), 'Checkout pay: 100% off enrolls for free (price_paid=0.00)');

    // =========================================================================
    // 7. COURSE COMPLETION CERTIFICATES (/certificate/{code})
    // =========================================================================
    check(httpReq('GET', $baseUrl . '/certificate/INVALIDCODE00000')['status'] === 404, 'Certificates: unknown code returns 404');

    if (count($course1Lessons) >= 2) {
        $inL = implode(',', array_fill(0, count($course1Lessons), '?'));
        $pdo->prepare("DELETE FROM lesson_progress WHERE student_id = 7 AND lesson_id IN ({$inL})")->execute($course1Lessons);
        $pdo->prepare('DELETE FROM certificates WHERE enrollment_id = 1')->execute();

        $lastIdx = count($course1Lessons) - 1;
        for ($i = 0; $i < $lastIdx; $i++) {
            httpReq('POST', "{$baseUrl}/api/lessons/{$course1Lessons[$i]}/complete", $noyon['cookie'], jsonHeaders($noyon['csrf']), '{}');
        }
        $lastLesson = $course1Lessons[$lastIdx];
        $comp1 = httpReq('POST', "{$baseUrl}/api/lessons/{$lastLesson}/complete", $noyon['cookie'], jsonHeaders($noyon['csrf']), '{}');
        $comp2 = httpReq('POST', "{$baseUrl}/api/lessons/{$lastLesson}/complete", $noyon['cookie'], jsonHeaders($noyon['csrf']), '{}');
        $certCode = (string) ($comp1['json']['data']['certificate_code'] ?? '');
        check(
            $comp1['status'] === 200 && preg_match('/^[A-Z0-9]{16}$/', $certCode) === 1
            && !empty($comp1['json']['data']['certificate_newly_issued'])
            && ($comp2['json']['data']['certificate_code'] ?? '') === $certCode
            && empty($comp2['json']['data']['certificate_newly_issued']),
            'Certificates: 100% completion auto-issues CHAR(16) code once (double-submit idempotent)'
        );

        $pubCert = httpReq('GET', "{$baseUrl}/certificate/{$certCode}");
        check(
            $pubCert['status'] === 200
            && str_contains($pubCert['body'], 'Valid')
            && str_contains($pubCert['body'], $certCode)
            && str_contains($pubCert['body'], 'id="printCertificateBtn"'),
            'Certificates: public guest GET /certificate/{code} -> 200 with Valid badge & PDF print button'
        );
    }

    // =========================================================================
    // 8. ACCESSIBILITY & DARK-MODE CONTRAST INVARIANTS
    // =========================================================================
    $mainView = (string) file_get_contents($rootDir . '/app/Views/layouts/main.php');
    $chatView = (string) file_get_contents($rootDir . '/app/Views/messages/show.php');
    $checkoutView = (string) file_get_contents($rootDir . '/app/Views/checkout/show.php')
        . (string) file_get_contents($rootDir . '/app/Views/partials/checkout_summary.php');
    $resetView = (string) file_get_contents($rootDir . '/app/Views/auth/reset_password.php');
    $cssText = (string) file_get_contents($rootDir . '/public/assets/css/style.css');

    check(str_contains($mainView, 'id="toastContainer"') && str_contains($mainView, 'aria-live="polite"'), 'A11y: global toast container declares aria-live="polite"');
    check(str_contains($chatView, 'role="log"') && str_contains($chatView, 'aria-live="polite"'), 'A11y: chat thread declares role="log" and aria-live="polite"');
    check(str_contains($checkoutView, 'id="couponFeedback"') && str_contains($checkoutView, 'aria-live="polite"') && str_contains($resetView, 'aria-live="polite"'), 'A11y: coupon feedback and password strength declare aria-live="polite"');
    check(
        str_contains($cssText, ':focus-visible')
        && str_contains($cssText, '.tc-chat-bubble-mine') && str_contains($cssText, 'color: var(--tc-primary-text);')
        && str_contains($cssText, 'size: A4 landscape')
        && str_contains($cssText, '.tc-bottom-tabs,'),
        'A11y & Print: visible focus rings, dark-mode bubble contrast token, and A4 landscape print CSS present'
    );

} finally {
    // Restore all mutated rows & remove temporary test records cleanly
    if ($noahBefore) {
        $pdo->prepare('UPDATE users SET password_hash = ?, session_version = ? WHERE id = 9')
            ->execute([$noahBefore['password_hash'], $noahBefore['session_version']]);
    }
    if (!empty($course1Lessons)) {
        $inL = implode(',', array_fill(0, count($course1Lessons), '?'));
        $pdo->prepare("DELETE FROM lesson_progress WHERE student_id = 7 AND lesson_id IN ({$inL})")->execute($course1Lessons);
        $insP = $pdo->prepare('INSERT IGNORE INTO lesson_progress (student_id, lesson_id) VALUES (7, ?)');
        foreach ($noyonCourse1Progress as $lid) {
            $insP->execute([$lid]);
        }
    }
    $pdo->prepare('DELETE FROM certificates WHERE id > ?')->execute([$beforeCertId]);
    $pdo->prepare('DELETE FROM payments WHERE id > ?')->execute([$beforePayId]);
    $pdo->prepare('DELETE FROM enrollments WHERE id > ?')->execute([$beforeEnrollId]);
    $pdo->prepare('DELETE FROM coupons WHERE id > ?')->execute([$beforeCouponId]);
    $pdo->prepare('DELETE FROM reports WHERE id > ?')->execute([$beforeReportId]);
    $pdo->prepare('DELETE FROM messages WHERE id > ?')->execute([$beforeMsgId]);
    $pdo->prepare('DELETE FROM conversations WHERE id > ?')->execute([$beforeConvId]);
    $pdo->prepare('DELETE FROM bookings WHERE id > ?')->execute([$beforeBookingId]);
    $pdo->prepare('DELETE FROM availability_slots WHERE id > ?')->execute([$beforeSlotId]);
    $pdo->prepare('DELETE FROM favorites WHERE id > ?')->execute([$beforeFavId]);
    $pdo->prepare('DELETE FROM course_reviews WHERE id > ?')->execute([$beforeReviewId]);
    if ($existingNoyonReview) {
        $pdo->prepare('UPDATE course_reviews SET rating = ?, comment = ? WHERE id = ?')
            ->execute([$existingNoyonReview['rating'], $existingNoyonReview['comment'], $existingNoyonReview['id']]);
    }
    if ($course1Before) {
        $pdo->prepare('UPDATE courses SET rating_avg = ?, rating_count = ? WHERE id = 1')
            ->execute([$course1Before['rating_avg'], $course1Before['rating_count']]);
    }
    $pdo->prepare('DELETE FROM password_resets WHERE id > ?')->execute([$beforeResetId]);
    $pdo->prepare('DELETE FROM notifications WHERE id > ?')->execute([$beforeNotifId]);
    $pdo->prepare("DELETE FROM rate_limits WHERE rate_key LIKE 'pw_reset:%' OR rate_key LIKE 'chat:msg:%'")->execute();
    $pdo->prepare('UPDATE messages SET read_at = NULL WHERE id = 2')->execute();

    foreach ($cookieFiles as $cf) {
        if (is_file($cf)) {
            @unlink($cf);
        }
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
