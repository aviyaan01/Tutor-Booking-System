<?php
/**
 * CLI Verification, Trust & Location Security & Access Test Suite.
 * Logs in as seeded users via cURL and prints PASS/FAIL for every security invariant.
 *
 * Usage:
 *   php tutorconnect/tests/verification_test.php --base-url=http://localhost:8000
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config/config.php';

$baseUrl = 'http://localhost:8000';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    }
}

echo "=== TutorConnect Verification, Trust & Location Security Test ===\n";
echo "Target: {$baseUrl}\n\n";

$passed = 0;
$failed = 0;

function assertCheck(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

function httpRequest(string $method, string $url, string $cookieFile, array $headers = [], mixed $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $respBody = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'status' => $status,
        'body' => $respBody,
        'json' => json_decode($respBody, true),
    ];
}

function loginAs(string $baseUrl, string $email, string $password, string $cookieFile): string
{
    $loginPage = httpRequest('GET', $baseUrl . '/login', $cookieFile);
    if ($loginPage['status'] !== 200 || !preg_match('/name="csrf-token"\s+content="([^"]+)"/', $loginPage['body'], $m)) {
        throw new RuntimeException("Could not extract login CSRF token for {$email} (HTTP {$loginPage['status']}).");
    }

    $post = httpRequest('POST', $baseUrl . '/login', $cookieFile, [], http_build_query([
        '_csrf' => $m[1],
        'email' => $email,
        'password' => $password,
    ]));
    if ($post['status'] !== 302) {
        throw new RuntimeException("Login failed for {$email} (HTTP {$post['status']}).");
    }

    $profilePage = httpRequest('GET', $baseUrl . '/profile', $cookieFile);
    if (!preg_match('/name="csrf-token"\s+content="([^"]+)"/', $profilePage['body'], $m2)) {
        throw new RuntimeException("Could not extract session CSRF token for {$email}.");
    }
    return $m2[1];
}

// Connect to DB for controlled test fixtures and cleanup
$dbConfig = require $rootDir . '/config/database.php';
$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $dbConfig['host'] ?? '127.0.0.1',
    (int) ($dbConfig['port'] ?? 3306),
    $dbConfig['dbname'] ?? 'tutorconnect',
    $dbConfig['charset'] ?? 'utf8mb4'
);
$pdo = new PDO($dsn, (string) ($dbConfig['user'] ?? 'root'), (string) ($dbConfig['pass'] ?? ''), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$tmpDir = sys_get_temp_dir() . '/tc_verif_suite_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0755, true);

// Snapshot seeded state so every run restores cleanly
$mayaUserBefore = $pdo->query('SELECT phone, email_verified_at, phone_verified_at FROM users WHERE id = 2')->fetch();
$mayaProfBefore = $pdo->query('SELECT tutor_type, institution_id, institution_email, institution_email_verified_at, verification_status, verified FROM tutor_profiles WHERE user_id = 2')->fetch();
$alexProfBefore = $pdo->query('SELECT tutor_type, student_valid_until, verification_status, verified, mode, teaching_venues FROM tutor_profiles WHERE user_id = 3')->fetch();
$maxNotifId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM notifications')->fetchColumn();
$maxAuditId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();

$createdDocIds = [];
$createdFiles = [];
$createdSlotIds = [];
$createdBookingIds = [];

try {
    $guestCookie = $tmpDir . '/guest.cookie';
    $saraCookie = $tmpDir . '/sara.cookie';
    $mayaCookie = $tmpDir . '/maya.cookie';
    $alexCookie = $tmpDir . '/alex.cookie';
    $adminCookie = $tmpDir . '/admin.cookie';

    $saraCsrf = loginAs($baseUrl, 'sara@tutorconnect.local', 'Password123', $saraCookie);
    $mayaCsrf = loginAs($baseUrl, 'maya@tutorconnect.local', 'Password123', $mayaCookie);
    $alexCsrf = loginAs($baseUrl, 'alex@tutorconnect.local', 'Password123', $alexCookie);
    $adminCsrf = loginAs($baseUrl, 'admin@tutorconnect.local', 'Password123', $adminCookie);

    $mayaHeaders = ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $mayaCsrf];
    $saraHeaders = ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $saraCsrf];

    // Clear rate limits for user 2 so test is deterministic
    $pdo->exec("DELETE FROM rate_limits WHERE rate_key LIKE 'verify_%:user:2'");
    $pdo->exec("DELETE FROM email_tokens WHERE user_id = 2");
    $pdo->exec("DELETE FROM phone_otps WHERE user_id = 2");

    // 1. Wrong institution email domain rejected
    // Ensure Maya has institution_id = 1 (University of Dhaka, domain du.ac.bd)
    $pdo->exec("UPDATE tutor_profiles SET tutor_type = 'teacher', institution_id = 1 WHERE user_id = 2");
    $rWrongDomain = httpRequest('POST', $baseUrl . '/api/verify/email/send', $mayaCookie, $mayaHeaders, json_encode([
        'email' => 'maya@gmail.com',
    ]));
    assertCheck(
        'Wrong institution email domain rejected (422)',
        $rWrongDomain['status'] === 422,
        'HTTP ' . $rWrongDomain['status']
    );

    // 2. Email token cannot be reused or used after expiry
    $rawTok1 = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO email_tokens (user_id, email, token_hash, purpose, expires_at) VALUES (2, 'maya@du.ac.bd', ?, 'institution_email', ?)")
        ->execute([hash('sha256', $rawTok1), gmdate('Y-m-d H:i:s', time() + 3600)]);
    $rTokFirst = httpRequest('GET', $baseUrl . '/verify/email/' . $rawTok1, $mayaCookie);
    $rTokReuse = httpRequest('GET', $baseUrl . '/verify/email/' . $rawTok1, $mayaCookie);
    assertCheck(
        'Email token works once and cannot be reused (200 then 400)',
        $rTokFirst['status'] === 200 && $rTokReuse['status'] === 400,
        "first={$rTokFirst['status']}, reuse={$rTokReuse['status']}"
    );

    $rawTokExp = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO email_tokens (user_id, email, token_hash, purpose, expires_at) VALUES (2, 'maya@du.ac.bd', ?, 'institution_email', ?)")
        ->execute([hash('sha256', $rawTokExp), gmdate('Y-m-d H:i:s', time() - 3600)]);
    $rTokExp = httpRequest('GET', $baseUrl . '/verify/email/' . $rawTokExp, $mayaCookie);
    assertCheck(
        'Expired email token rejected (400)',
        $rTokExp['status'] === 400,
        'HTTP ' . $rTokExp['status']
    );

    // 3 & 4. OTP resend limit (429) and OTP locks after 3 wrong attempts
    $rOtpSend1 = httpRequest('POST', $baseUrl . '/api/verify/phone/send', $mayaCookie, $mayaHeaders, json_encode([
        'phone' => '01711000088',
    ]));
    $rOtpResend = httpRequest('POST', $baseUrl . '/api/verify/phone/send', $mayaCookie, $mayaHeaders, json_encode([
        'phone' => '01711000088',
    ]));
    assertCheck(
        'OTP resend rate limit enforced (200 then 429)',
        $rOtpSend1['status'] === 200 && $rOtpResend['status'] === 429,
        "send1={$rOtpSend1['status']}, resend={$rOtpResend['status']}"
    );

    $devCode = (string) ($rOtpSend1['json']['data']['dev_code'] ?? '123456');
    $wrongCode = $devCode === '000000' ? '999999' : '000000';
    $w1 = httpRequest('POST', $baseUrl . '/api/verify/phone/confirm', $mayaCookie, $mayaHeaders, json_encode(['code' => $wrongCode]));
    $w2 = httpRequest('POST', $baseUrl . '/api/verify/phone/confirm', $mayaCookie, $mayaHeaders, json_encode(['code' => $wrongCode]));
    $w3 = httpRequest('POST', $baseUrl . '/api/verify/phone/confirm', $mayaCookie, $mayaHeaders, json_encode(['code' => $wrongCode]));
    $afterLock = httpRequest('POST', $baseUrl . '/api/verify/phone/confirm', $mayaCookie, $mayaHeaders, json_encode(['code' => $devCode]));
    assertCheck(
        'OTP locks after 3 wrong attempts and rejects valid code afterward',
        $w1['status'] === 422 && $w2['status'] === 422 && $w3['status'] === 422
        && str_contains(strtolower((string) ($w3['json']['message'] ?? '')), 'locked')
        && $afterLock['status'] === 422,
        '3rd=' . ($w3['json']['message'] ?? '')
    );

    // 5. .exe renamed to .jpg rejected via finfo
    $exeAsJpg = $tmpDir . '/malware.jpg';
    file_put_contents($exeAsJpg, "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00" . str_repeat("\x00", 256));
    $rExe = httpRequest('POST', $baseUrl . '/api/verify/documents', $mayaCookie, [
        'Accept: application/json',
        'X-CSRF-Token: ' . $mayaCsrf,
    ], [
        'doc_type' => 'teacher_id',
        'consent' => '1',
        'file' => new CURLFile($exeAsJpg, 'image/jpeg', 'malware.jpg'),
    ]);
    assertCheck(
        '.exe renamed to .jpg rejected (422)',
        $rExe['status'] === 422,
        $rExe['json']['message'] ?? ('HTTP ' . $rExe['status'])
    );

    // 6. File over 5 MB rejected
    $bigPdf = $tmpDir . '/oversized.pdf';
    file_put_contents($bigPdf, "%PDF-1.4\n" . str_repeat('A', (5 * 1024 * 1024) + 102400));
    $rBig = httpRequest('POST', $baseUrl . '/api/verify/documents', $mayaCookie, [
        'Accept: application/json',
        'X-CSRF-Token: ' . $mayaCsrf,
    ], [
        'doc_type' => 'teacher_id',
        'consent' => '1',
        'file' => new CURLFile($bigPdf, 'application/pdf', 'oversized.pdf'),
    ]);
    assertCheck(
        'File over 5 MB rejected (422 or 413)',
        in_array($rBig['status'], [413, 422], true),
        'HTTP ' . $rBig['status']
    );

    // 7 & 8. Upload a real PNG for Maya -> another tutor cannot read it; logged-out & non-admin get 403 on /admin/verification/file/{id}
    $validPng = $tmpDir . '/maya_id.png';
    file_put_contents($validPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $rUploadOk = httpRequest('POST', $baseUrl . '/api/verify/documents', $mayaCookie, [
        'Accept: application/json',
        'X-CSRF-Token: ' . $mayaCsrf,
    ], [
        'doc_type' => 'teacher_id',
        'consent' => '1',
        'file' => new CURLFile($validPng, 'image/png', 'maya_id.png'),
    ]);
    $mayaDocId = (int) ($rUploadOk['json']['data']['document']['id'] ?? 0);
    if ($mayaDocId > 0) {
        $createdDocIds[] = $mayaDocId;
        $rel = (string) $pdo->query("SELECT file_path FROM verification_documents WHERE id = {$mayaDocId}")->fetchColumn();
        if ($rel !== '') {
            $createdFiles[] = VERIFICATION_STORAGE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        }
    }

    $rAlexDocs = httpRequest('GET', $baseUrl . '/api/verify/documents', $alexCookie, ['Accept: application/json']);
    $alexDocIds = array_column($rAlexDocs['json']['data']['documents'] ?? [], 'id');
    $rAlexAdmin = httpRequest('GET', $baseUrl . '/api/admin/verification/2', $alexCookie, ['Accept: application/json']);
    assertCheck(
        'Another tutor cannot read my verification status or documents',
        $mayaDocId > 0 && !in_array($mayaDocId, $alexDocIds, true) && $rAlexAdmin['status'] === 403,
        "alexAdminHTTP={$rAlexAdmin['status']}"
    );

    $rGuestFile = httpRequest('GET', $baseUrl . '/admin/verification/file/' . $mayaDocId, $guestCookie);
    $rTutorFile = httpRequest('GET', $baseUrl . '/admin/verification/file/' . $mayaDocId, $mayaCookie);
    $rStudentFile = httpRequest('GET', $baseUrl . '/admin/verification/file/' . $mayaDocId, $saraCookie);
    $rAdminFile = httpRequest('GET', $baseUrl . '/admin/verification/file/' . $mayaDocId, $adminCookie);
    assertCheck(
        'Logged-out and non-admin requests to /admin/verification/file/{id} get 403 (admin gets 200)',
        $rGuestFile['status'] === 403 && $rTutorFile['status'] === 403 && $rStudentFile['status'] === 403 && $rAdminFile['status'] === 200,
        "guest={$rGuestFile['status']}, tutor={$rTutorFile['status']}, student={$rStudentFile['status']}, admin={$rAdminFile['status']}"
    );

    // 9 & 12. Student tutor with past student_valid_until excluded from search after cli/expire_students.php + verified flag stays in sync
    $pdo->exec("UPDATE tutor_profiles SET tutor_type = 'student', verification_status = 'verified', verified = 1, student_valid_until = '2025-01-01' WHERE user_id = 3");
    $phpBin = PHP_BINARY;
    shell_exec(escapeshellarg($phpBin) . ' ' . escapeshellarg($rootDir . '/cli/expire_students.php') . ' 2>&1');

    $alexAfterExp = $pdo->query('SELECT verification_status, verified FROM tutor_profiles WHERE user_id = 3')->fetch();
    $rSearchExp = httpRequest('GET', $baseUrl . '/api/tutors?q=Alex', $guestCookie, ['Accept: application/json']);
    $foundAlexIds = array_column($rSearchExp['json']['data']['items'] ?? [], 'user_id');
    assertCheck(
        'Student tutor with past student_valid_until excluded from search after expire_students.php',
        !in_array(3, $foundAlexIds, true),
        'foundIds=' . implode(',', $foundAlexIds)
    );
    assertCheck(
        'Old verified flag stays in sync with verification_status (expired -> verified=0)',
        ($alexAfterExp['verification_status'] ?? '') === 'expired' && (int) ($alexAfterExp['verified'] ?? -1) === 0,
        'status=' . ($alexAfterExp['verification_status'] ?? '') . ', verified=' . ($alexAfterExp['verified'] ?? '')
    );

    // Restore Alex as verified for booking & public profile checks
    $pdo->exec("UPDATE tutor_profiles SET verification_status = 'verified', verified = 1, mode = 'both', teaching_venues = 'public_place,campus' WHERE user_id = 3");

    // 10. Offline booking in an area the tutor does not serve is rejected
    $alexAreas = array_map('intval', $pdo->query('SELECT location_id FROM tutor_locations WHERE tutor_id = 3')->fetchAll(PDO::FETCH_COLUMN));
    $excludeSql = !empty($alexAreas) ? 'AND id NOT IN (' . implode(',', $alexAreas) . ')' : '';
    $unservedAreaId = (int) $pdo->query("SELECT id FROM locations WHERE level = 'area' {$excludeSql} LIMIT 1")->fetchColumn();

    $startStr = gmdate('Y-m-d H:i:s', time() + 96 * 3600);
    $endStr = gmdate('Y-m-d H:i:s', time() + 97 * 3600);
    $pdo->prepare("INSERT INTO availability_slots (tutor_id, start_time, end_time, status) VALUES (3, ?, ?, 'open')")->execute([$startStr, $endStr]);
    $testSlotId = (int) $pdo->lastInsertId();
    $createdSlotIds[] = $testSlotId;

    $rBadAreaBook = httpRequest('POST', $baseUrl . '/api/bookings', $saraCookie, $saraHeaders, json_encode([
        'slot_id' => $testSlotId,
        'session_mode' => 'in_person',
        'venue_type' => 'public_place',
        'location_id' => $unservedAreaId,
    ]));
    assertCheck(
        'Offline booking in unserved area rejected (422)',
        $rBadAreaBook['status'] === 422,
        $rBadAreaBook['json']['message'] ?? ('HTTP ' . $rBadAreaBook['status'])
    );

    // 11. Public tutor page never contains an exact address or meeting_place
    $secretPlace = 'House 42, Secret Road 9B, Floor 5';
    $pdo->prepare("INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, active_slot_id, venue_type, location_id, meeting_place) VALUES (7, 3, ?, 'confirmed', 35.00, ?, 'public_place', ?, ?)")
        ->execute([$testSlotId, $testSlotId, $alexAreas[0] ?? $unservedAreaId, $secretPlace]);
    $createdBookingIds[] = (int) $pdo->lastInsertId();

    $rPubTutor = httpRequest('GET', $baseUrl . '/tutors/3', $guestCookie);
    assertCheck(
        'Public tutor page never contains exact address or meeting_place',
        $rPubTutor['status'] === 200 && !str_contains($rPubTutor['body'], $secretPlace),
        'HTTP ' . $rPubTutor['status']
    );
} finally {
    // Clean up all test rows, files, notifications, audit logs, and restore seeded tutor rows
    foreach ($createdBookingIds as $bid) {
        $pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$bid]);
    }
    foreach ($createdSlotIds as $sid) {
        $pdo->prepare('DELETE FROM availability_slots WHERE id = ?')->execute([$sid]);
    }
    foreach ($createdDocIds as $did) {
        $pdo->prepare('DELETE FROM verification_documents WHERE id = ?')->execute([$did]);
    }
    foreach ($createdFiles as $fp) {
        @unlink($fp);
    }
    $pdo->exec("DELETE FROM rate_limits WHERE rate_key LIKE 'verify_%:user:2'");
    $pdo->exec("DELETE FROM email_tokens WHERE user_id = 2");
    $pdo->exec("DELETE FROM phone_otps WHERE user_id = 2");
    $pdo->prepare('DELETE FROM notifications WHERE id > ?')->execute([$maxNotifId]);
    $pdo->prepare('DELETE FROM audit_logs WHERE id > ?')->execute([$maxAuditId]);

    $pdo->prepare('UPDATE users SET phone = ?, email_verified_at = ?, phone_verified_at = ? WHERE id = 2')->execute([
        $mayaUserBefore['phone'],
        $mayaUserBefore['email_verified_at'],
        $mayaUserBefore['phone_verified_at'],
    ]);
    $pdo->prepare('UPDATE tutor_profiles SET tutor_type = ?, institution_id = ?, institution_email = ?, institution_email_verified_at = ?, verification_status = ?, verified = ? WHERE user_id = 2')->execute([
        $mayaProfBefore['tutor_type'],
        $mayaProfBefore['institution_id'],
        $mayaProfBefore['institution_email'],
        $mayaProfBefore['institution_email_verified_at'],
        $mayaProfBefore['verification_status'],
        $mayaProfBefore['verified'],
    ]);
    $pdo->prepare('UPDATE tutor_profiles SET tutor_type = ?, student_valid_until = ?, verification_status = ?, verified = ?, mode = ?, teaching_venues = ? WHERE user_id = 3')->execute([
        $alexProfBefore['tutor_type'],
        $alexProfBefore['student_valid_until'],
        $alexProfBefore['verification_status'],
        $alexProfBefore['verified'],
        $alexProfBefore['mode'],
        $alexProfBefore['teaching_venues'],
    ]);

    array_map('unlink', glob($tmpDir . '/*') ?: []);
    @rmdir($tmpDir);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
