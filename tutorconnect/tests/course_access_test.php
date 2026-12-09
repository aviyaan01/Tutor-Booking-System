<?php
/**
 * CLI Access Control & Security Audit Test for Recorded Courses.
 *
 * Logs in as seeded users via PHP cURL and verifies:
 *  - Logged-out access to paid /video/{id} -> 403
 *  - Student enrolled in Course A accessing Course B (/video, /learn, /complete) -> 403
 *  - Tutor editing/managing/deleting another tutor's course -> 403
 *  - Role guards (/admin/courses, /api/tutor/course-stats) -> 403
 *  - Missing CSRF token -> 419
 *  - Price tampering at checkout (client sends 0.01 -> DB price 39.00 charged)
 *  - Double enrollment idempotency (free & paid)
 *  - Non-MP4 disguised upload rejected via finfo (422)
 *  - VideoUploader oversized / UPLOAD_ERR_INI_SIZE / 4K resolution rejection
 *
 * Usage:
 *   C:\xampp\php\php.exe tutorconnect/tests/course_access_test.php [--base-url=http://localhost:8000]
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

if (!function_exists('curl_init')) {
    fwrite(STDERR, "ERROR: PHP cURL extension is required to run this test.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/app/Core/Database.php';
require_once $rootDir . '/app/Services/VideoUploader.php';

use App\Core\Database;
use App\Services\VideoUploader;

$baseUrl = 'http://localhost:8000';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Usage: php tests/course_access_test.php [--base-url=http://localhost:8000]\n";
        exit(0);
    }
}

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
 * Execute an HTTP request with PHP cURL.
 *
 * @return array{status:int, body:string}
 */
function httpReq(
    string $url,
    string $method = 'GET',
    ?string $cookieFile = null,
    array $headers = [],
    mixed $postFields = null
): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    if ($postFields !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    }

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => is_string($body) ? $body : '',
    ];
}

/**
 * Log in a seeded user via /login and return their active session CSRF meta token.
 */
function loginAs(string $baseUrl, string $email, string $password, string $cookieFile): string
{
    $loginPage = httpReq($baseUrl . '/login', 'GET', $cookieFile);
    if (!preg_match('/name="_csrf"\s+value="([^"]+)"/', $loginPage['body'], $m)) {
        throw new RuntimeException("Could not extract login CSRF token for {$email} (HTTP {$loginPage['status']}).");
    }

    httpReq(
        $baseUrl . '/login',
        'POST',
        $cookieFile,
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['_csrf' => $m[1], 'email' => $email, 'password' => $password])
    );

    $home = httpReq($baseUrl . '/courses', 'GET', $cookieFile);
    if (!preg_match('/name="csrf-token"\s+content="([^"]+)"/', $home['body'], $cm)) {
        throw new RuntimeException("Could not extract session meta CSRF token after login for {$email}.");
    }
    return $cm[1];
}

echo "=== TutorConnect Recorded Courses Access & Security Test ===\n";
echo "Target: {$baseUrl}\n\n";

$tmpDir = sys_get_temp_dir();
$cookieNoyon = $tmpDir . DIRECTORY_SEPARATOR . 'tc_cat_noyon_' . uniqid() . '.txt';
$cookieMaya = $tmpDir . DIRECTORY_SEPARATOR . 'tc_cat_maya_' . uniqid() . '.txt';
$fakeMp4 = $tmpDir . DIRECTORY_SEPARATOR . 'tc_fake_' . uniqid() . '.mp4';
file_put_contents($fakeMp4, 'This is plain text disguised as an MP4 file.');

$pdo = Database::getConnection();
$maxNotifStmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM notifications');
$maxNotifStmt->execute();
$maxNotifId = (int) $maxNotifStmt->fetchColumn();

try {
    // 1. Logged-out access to paid non-preview lesson /video/8 -> 403
    $guestVideo = httpReq($baseUrl . '/video/8', 'GET');
    check($guestVideo['status'] === 403, 'Logged-out GET /video/8 (paid non-preview) -> 403', "got {$guestVideo['status']}");

    // Login as seeded student Noyon (enrolled in Courses #1 & #3; NOT enrolled in #2 or #4)
    $noyonCsrf = loginAs($baseUrl, 'noyon@tutorconnect.local', 'Password123', $cookieNoyon);
    // Login as seeded tutor Maya (owns Course #1; does NOT own Course #2)
    $mayaCsrf = loginAs($baseUrl, 'maya@tutorconnect.local', 'Password123', $cookieMaya);

    $noyonJsonHeaders = [
        'X-CSRF-Token: ' . $noyonCsrf,
        'Content-Type: application/json',
        'Accept: application/json',
        'X-Requested-With: XMLHttpRequest',
    ];
    $mayaJsonHeaders = [
        'X-CSRF-Token: ' . $mayaCsrf,
        'Content-Type: application/json',
        'Accept: application/json',
        'X-Requested-With: XMLHttpRequest',
    ];

    // 2. Student enrolled in Course A (#1/#3) requesting Course B (#4) paid lesson #11 -> 403
    $noyonOtherVideo = httpReq($baseUrl . '/video/11', 'GET', $cookieNoyon);
    check($noyonOtherVideo['status'] === 403, 'Student Noyon GET /video/11 (unenrolled Course #4) -> 403', "got {$noyonOtherVideo['status']}");

    $noyonOtherLearn = httpReq($baseUrl . '/learn/4', 'GET', $cookieNoyon);
    check($noyonOtherLearn['status'] === 403, 'Student Noyon GET /learn/4 (unenrolled Course #4) -> 403', "got {$noyonOtherLearn['status']}");

    $noyonOtherComplete = httpReq($baseUrl . '/api/lessons/11/complete', 'POST', $cookieNoyon, $noyonJsonHeaders, '{}');
    check($noyonOtherComplete['status'] === 403, 'Student Noyon POST /api/lessons/11/complete (unenrolled) -> 403', "got {$noyonOtherComplete['status']}");

    // 3. Tutor Maya editing / managing / deleting another tutor's Course #2 -> 403
    $mayaEditOther = httpReq($baseUrl . '/tutor/courses/2/edit', 'GET', $cookieMaya);
    check($mayaEditOther['status'] === 403, 'Tutor Maya GET /tutor/courses/2/edit (not owner) -> 403', "got {$mayaEditOther['status']}");

    $mayaLessonsOther = httpReq($baseUrl . '/tutor/courses/2/lessons', 'GET', $cookieMaya);
    check($mayaLessonsOther['status'] === 403, 'Tutor Maya GET /tutor/courses/2/lessons (not owner) -> 403', "got {$mayaLessonsOther['status']}");

    $mayaDeleteOther = httpReq($baseUrl . '/api/courses/2/delete', 'POST', $cookieMaya, $mayaJsonHeaders, '{}');
    check($mayaDeleteOther['status'] === 403, 'Tutor Maya POST /api/courses/2/delete (not owner) -> 403', "got {$mayaDeleteOther['status']}");

    // 4. Role guards: non-admin & non-tutor -> 403
    $noyonAdmin = httpReq($baseUrl . '/admin/courses', 'GET', $cookieNoyon);
    check($noyonAdmin['status'] === 403, 'Student Noyon GET /admin/courses -> 403', "got {$noyonAdmin['status']}");

    $noyonTutorStats = httpReq($baseUrl . '/api/tutor/course-stats', 'GET', $cookieNoyon, ['Accept: application/json']);
    check($noyonTutorStats['status'] === 403, 'Student Noyon GET /api/tutor/course-stats -> 403', "got {$noyonTutorStats['status']}");

    // 5. Missing CSRF token on mutating API route -> 419
    $noCsrf = httpReq($baseUrl . '/api/courses/2/enroll', 'POST', $cookieNoyon, ['Accept: application/json'], '{}');
    check($noCsrf['status'] === 419, 'POST /api/courses/2/enroll without CSRF token -> 419', "got {$noCsrf['status']}");

    // 6. Price tampering at checkout: client sends price=0.01, server must charge authoritative DB price
    $dbCourse4PriceStmt = $pdo->prepare('SELECT price FROM courses WHERE id = 4 LIMIT 1');
    $dbCourse4PriceStmt->execute();
    $expectedCourse4Price = round((float) $dbCourse4PriceStmt->fetchColumn(), 2);

    $tamperRes = httpReq(
        $baseUrl . '/api/checkout/4/pay',
        'POST',
        $cookieNoyon,
        $noyonJsonHeaders,
        json_encode(['price' => 0.01, 'amount' => 0.01])
    );
    $tamperJson = json_decode($tamperRes['body'], true);
    $paidAmount = (float) ($tamperJson['data']['amount'] ?? 0);
    $firstPaidEnrollmentId = (int) ($tamperJson['data']['enrollment_id'] ?? 0);
    check(
        $tamperRes['status'] === 200 && abs($paidAmount - $expectedCourse4Price) < 0.001 && $firstPaidEnrollmentId > 0,
        "Price tampering blocked: forged 0.01 ignored, DB price {$expectedCourse4Price} recorded",
        "status={$tamperRes['status']} amount={$paidAmount}"
    );

    // 7. Double enrollment idempotency (paid & free)
    $repeatPaid = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $cookieNoyon, $noyonJsonHeaders, '{}');
    $repeatPaidJson = json_decode($repeatPaid['body'], true);
    check(
        $repeatPaid['status'] === 200 && (int) ($repeatPaidJson['data']['enrollment_id'] ?? 0) === $firstPaidEnrollmentId,
        'Double paid checkout is idempotent (same enrollment_id, no duplicate)',
        "status={$repeatPaid['status']}"
    );

    $freeCourseStmt = $pdo->prepare("SELECT id FROM courses WHERE status = 'published' AND price = 0 ORDER BY id ASC LIMIT 1");
    $freeCourseStmt->execute();
    $freeCourseId = (int) $freeCourseStmt->fetchColumn();
    $free1 = httpReq($baseUrl . "/api/courses/{$freeCourseId}/enroll", 'POST', $cookieNoyon, $noyonJsonHeaders, '{}');
    $free2 = httpReq($baseUrl . "/api/courses/{$freeCourseId}/enroll", 'POST', $cookieNoyon, $noyonJsonHeaders, '{}');
    $free1Json = json_decode($free1['body'], true);
    $free2Json = json_decode($free2['body'], true);
    check(
        $free1['status'] === 200
        && $free2['status'] === 200
        && (int) ($free1Json['data']['enrollment_id'] ?? 0) > 0
        && (int) ($free1Json['data']['enrollment_id'] ?? 0) === (int) ($free2Json['data']['enrollment_id'] ?? -1),
        'Double free enrollment is idempotent (same enrollment_id, no duplicate)',
        "s1={$free1['status']} s2={$free2['status']}"
    );

    // 8. Disguised non-MP4 upload rejected via finfo -> 422
    $fakeUpload = httpReq(
        $baseUrl . '/api/courses/1/lessons',
        'POST',
        $cookieMaya,
        [
            'X-CSRF-Token: ' . $mayaCsrf,
            'Accept: application/json',
            'X-Requested-With: XMLHttpRequest',
        ],
        [
            'title' => 'Disguised Non-MP4 Upload',
            'video' => new CURLFile($fakeMp4, 'video/mp4', 'fake.mp4'),
        ]
    );
    check(
        $fakeUpload['status'] === 422 && str_contains($fakeUpload['body'], 'Only MP4 video files'),
        'Non-MP4 disguised file rejected server-side via finfo (422)',
        "status={$fakeUpload['status']}"
    );

    // 9. VideoUploader unit checks: UPLOAD_ERR_INI_SIZE, >300MB, and 4K resolution rejection
    $vu = new VideoUploader();
    $iniErr = $vu->upload(1, ['error' => UPLOAD_ERR_INI_SIZE]);
    check(
        !$iniErr['ok'] && str_contains($iniErr['message'], 'server limit'),
        'VideoUploader maps UPLOAD_ERR_INI_SIZE to friendly server limit error',
        $iniErr['message']
    );

    $oversizeErr = $vu->upload(1, [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => $fakeMp4,
        'size' => MAX_VIDEO_BYTES + 1,
    ]);
    check(
        !$oversizeErr['ok'] && str_contains($oversizeErr['message'], '300 MB'),
        'VideoUploader rejects oversized (>300 MB) video file',
        $oversizeErr['message']
    );

    check(
        !$vu->withinMaxResolution(3840, 2160)
        && !$vu->withinMaxResolution(2160, 3840)
        && $vu->withinMaxResolution(2560, 1440)
        && $vu->withinMaxResolution(1440, 2560)
        && str_contains($vu->resolutionErrorMessage(3840, 2160), '3840x2160 (4K)'),
        'VideoUploader enforces orientation-aware 2K max (rejects 4K landscape & portrait)'
    );
} finally {
    // Clean up only the test rows created for Noyon on Courses #2 and #4
    $delPay = $pdo->prepare('DELETE FROM payments WHERE student_id = ? AND course_id IN (?, ?)');
    $delPay->execute([7, 2, 4]);
    $delEnr = $pdo->prepare('DELETE FROM enrollments WHERE student_id = ? AND course_id IN (?, ?)');
    $delEnr->execute([7, 2, 4]);
    $delNotif = $pdo->prepare('DELETE FROM notifications WHERE id > ?');
    $delNotif->execute([$maxNotifId]);

    @unlink($cookieNoyon);
    @unlink($cookieMaya);
    @unlink($fakeMp4);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
