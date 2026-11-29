<?php
/**
 * TutorConnect Concurrent Double-Booking Stress Test (CLI)
 *
 * Verifies that atomic row locking (SELECT ... FOR UPDATE) + UNIQUE(active_slot_id)
 * allow EXACTLY ONE booking when 20 students submit POST /api/bookings for the same
 * open slot at the exact same time.
 *
 * ---------------------------------------------------------------------------
 * HOW TO RUN
 * ---------------------------------------------------------------------------
 * 1. Prerequisites:
 *    - Start XAMPP Apache and MySQL (recommended for true multi-process concurrency).
 *      (Note: PHP's single-threaded `php -S` dev server handles one request at a time;
 *      Apache/XAMPP executes requests concurrently in parallel worker threads.)
 *    - Ensure `config/database.php` is configured and `database/schema.sql` is imported.
 *    - PHP `curl` and `pdo_mysql` extensions must be enabled.
 *
 * 2. Run from the `tutorconnect/` directory:
 *    php tests/concurrency_test.php
 *
 *    Or specify a custom base URL / concurrency count / cleanup flag:
 *    php tests/concurrency_test.php --base-url=http://localhost/Tutor-Booking-System/tutorconnect/public
 *    php tests/concurrency_test.php --base-url=http://localhost/tutorconnect/public --students=20 --cleanup
 *
 *    You can also set the BASE_URL environment variable:
 *    BASE_URL=http://localhost/tutorconnect/public php tests/concurrency_test.php
 *
 * 3. Expected Result:
 *    - Succeeded (HTTP 201): 1
 *    - Conflict  (HTTP 409): 19
 *    - Other HTTP errors:    0
 *    - Final slot status:    booked (with exactly 1 booking row & active_slot_id = slot.id)
 *    - Exit code: 0 on PASS, 1 on FAIL
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line (CLI).\n");
}

$options = getopt('', ['base-url::', 'students::', 'cleanup', 'help']);

if (isset($options['help'])) {
    echo <<<TXT
TutorConnect Concurrency Test (CLI)

Usage:
  php tests/concurrency_test.php [options]

Options:
  --base-url=URL   Base URL of TutorConnect public front controller
                   (default: BASE_URL env var or http://localhost/Tutor-Booking-System/tutorconnect/public)
  --students=N     Number of simultaneous student requests (default: 20, min: 2, max: 50)
  --cleanup        Delete the created test booking and test slot after printing results
  --help           Show this help message

Example:
  php tests/concurrency_test.php --base-url=http://localhost/tutorconnect/public --students=20

TXT;
    exit(0);
}

if (!extension_loaded('curl')) {
    fwrite(STDERR, "[ERROR] PHP curl extension is required to run this test.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';
require_once dirname(__DIR__) . '/app/Core/Database.php';

use App\Core\Database;

$defaultBaseUrl = getenv('BASE_URL') ?: 'http://localhost/Tutor-Booking-System/tutorconnect/public';
$baseUrl = rtrim((string) ($options['base-url'] ?? $defaultBaseUrl), '/');
$numStudents = isset($options['students']) ? max(2, min(50, (int) $options['students'])) : 20;
$shouldCleanup = isset($options['cleanup']);
$testPassword = 'ConcurrencyTest123!';

echo "=== TutorConnect Concurrency Booking Test ===\n";
echo "Target URL : {$baseUrl}/api/bookings\n";
echo "Students   : {$numStudents} simultaneous requests\n\n";

try {
    $pdo = Database::getConnection();
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Database connection failed: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Ensure XAMPP MySQL is running and config/database.php points to the tutorconnect database.\n");
    exit(1);
}

$cookieFiles = [];
$slotId = null;

try {
    // -----------------------------------------------------------------------
    // 1. Find or create an active, verified tutor + create one open future slot
    // -----------------------------------------------------------------------
    $tutorStmt = $pdo->prepare(
        "SELECT u.id, u.name
         FROM users u
         INNER JOIN tutor_profiles tp ON tp.user_id = u.id
         WHERE u.role = ? AND u.status = ? AND tp.verified = ?
         ORDER BY u.id ASC
         LIMIT 1"
    );
    $tutorStmt->execute(['tutor', 'active', 1]);
    $tutor = $tutorStmt->fetch();

    if (!$tutor) {
        $tutorEmail = 'conc_tutor@tutorconnect.test';
        $findTutor = $pdo->prepare('SELECT id, name FROM users WHERE email = ? LIMIT 1');
        $findTutor->execute([$tutorEmail]);
        $existingTutor = $findTutor->fetch();

        if ($existingTutor) {
            $tutorId = (int) $existingTutor['id'];
            $tutorName = (string) $existingTutor['name'];
            $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute(['active', $tutorId]);
            $pdo->prepare('UPDATE tutor_profiles SET verified = 1 WHERE user_id = ?')->execute([$tutorId]);
        } else {
            $insTutor = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)'
            );
            $insTutor->execute([
                'Concurrency Test Tutor',
                $tutorEmail,
                password_hash($testPassword, PASSWORD_DEFAULT),
                'tutor',
                'active',
            ]);
            $tutorId = (int) $pdo->lastInsertId();
            $tutorName = 'Concurrency Test Tutor';

            $insProfile = $pdo->prepare(
                'INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insProfile->execute([$tutorId, 'Automated concurrency test tutor.', 500.00, 'online', 'MSc CS', 5, 1]);
        }
    } else {
        $tutorId = (int) $tutor['id'];
        $tutorName = (string) $tutor['name'];
    }

    // Create a fresh open future slot (~45-90 days ahead to avoid overlap)
    $offsetDays = random_int(45, 120);
    $offsetHour = random_int(8, 18);
    $startDt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify("+{$offsetDays} days")
        ->setTime($offsetHour, 0, 0);
    $endDt = $startDt->modify('+1 hour');

    $slotIns = $pdo->prepare(
        'INSERT INTO availability_slots (tutor_id, start_time, end_time, status) VALUES (?, ?, ?, ?)'
    );
    $slotIns->execute([
        $tutorId,
        $startDt->format('Y-m-d H:i:s'),
        $endDt->format('Y-m-d H:i:s'),
        'open',
    ]);
    $slotId = (int) $pdo->lastInsertId();
    echo "[SETUP] Created open slot #{$slotId} for tutor #{$tutorId} ({$tutorName}) at {$startDt->format('Y-m-d H:i')} UTC\n";

    // -----------------------------------------------------------------------
    // 2. Ensure 20 active test student accounts exist (and clear login throttle)
    // -----------------------------------------------------------------------
    $students = [];
    $passwordHash = password_hash($testPassword, PASSWORD_DEFAULT);

    $findStudent = $pdo->prepare('SELECT id, name, email FROM users WHERE email = ? LIMIT 1');
    $createStudent = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)'
    );
    $resetStudent = $pdo->prepare(
        'UPDATE users SET password_hash = ?, role = ?, status = ? WHERE id = ?'
    );
    $clearThrottle = $pdo->prepare('DELETE FROM login_attempts WHERE email = ?');

    for ($i = 1; $i <= $numStudents; $i++) {
        $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $email = "conc_student_{$num}@tutorconnect.test";
        $name = "Concurrency Student {$num}";

        $findStudent->execute([$email]);
        $row = $findStudent->fetch();

        if ($row) {
            $studentId = (int) $row['id'];
            $resetStudent->execute([$passwordHash, 'student', 'active', $studentId]);
        } else {
            $createStudent->execute([$name, $email, $passwordHash, 'student', 'active']);
            $studentId = (int) $pdo->lastInsertId();
        }

        try {
            $clearThrottle->execute([$email]);
        } catch (Throwable $ignored) {
            // login_attempts table may be optional in minimal setups
        }

        $students[] = [
            'index' => $i,
            'id' => $studentId,
            'name' => $name,
            'email' => $email,
        ];
    }
    echo "[SETUP] Prepared {$numStudents} active test student accounts.\n";

    // -----------------------------------------------------------------------
    // 3. Log in each student via cURL to obtain a valid session cookie + CSRF token
    // -----------------------------------------------------------------------
    echo "[AUTH]  Logging in {$numStudents} students via {$baseUrl}/login ...\n";
    $sessions = [];

    foreach ($students as $student) {
        $cookieFile = tempnam(sys_get_temp_dir(), 'tc_conc_');
        if ($cookieFile === false) {
            throw new RuntimeException('Failed to create temporary cookie jar file.');
        }
        $cookieFiles[] = $cookieFile;

        // 3a. GET /login to fetch initial session cookie and _csrf form token
        $chGet = curl_init("{$baseUrl}/login");
        curl_setopt_array($chGet, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEJAR => $cookieFile,
            CURLOPT_COOKIEFILE => $cookieFile,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $loginHtml = curl_exec($chGet);
        $getHttpCode = (int) curl_getinfo($chGet, CURLINFO_HTTP_CODE);
        $getErr = curl_error($chGet);
        curl_close($chGet);
        unset($chGet); // Flush COOKIEJAR to disk in PHP 8+

        if ($loginHtml === false || $getHttpCode !== 200) {
            throw new RuntimeException(
                "GET {$baseUrl}/login failed for {$student['email']} (HTTP {$getHttpCode}): {$getErr}"
            );
        }

        if (!preg_match('/name="_csrf"\s+value="([^"]+)"/i', $loginHtml, $csrfMatch)) {
            throw new RuntimeException("Could not find _csrf token on {$baseUrl}/login page.");
        }
        $loginCsrf = html_entity_decode($csrfMatch[1], ENT_QUOTES, 'UTF-8');

        // 3b. POST /login to authenticate and capture authenticated session CSRF meta token
        $chPost = curl_init("{$baseUrl}/login");
        curl_setopt_array($chPost, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                '_csrf' => $loginCsrf,
                'email' => $student['email'],
                'password' => $testPassword,
            ]),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEJAR => $cookieFile,
            CURLOPT_COOKIEFILE => $cookieFile,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $dashHtml = curl_exec($chPost);
        $postHttpCode = (int) curl_getinfo($chPost, CURLINFO_HTTP_CODE);
        $finalUrl = (string) curl_getinfo($chPost, CURLINFO_EFFECTIVE_URL);
        $postErr = curl_error($chPost);
        curl_close($chPost);
        unset($chPost); // Flush updated authenticated PHPSESSID to cookie jar in PHP 8+

        if ($dashHtml === false || $postHttpCode !== 200 || str_ends_with(rtrim($finalUrl, '/'), '/login')) {
            throw new RuntimeException(
                "Login failed for {$student['email']} (HTTP {$postHttpCode}, URL: {$finalUrl}): {$postErr}"
            );
        }

        if (!preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $dashHtml, $metaMatch)) {
            throw new RuntimeException("Could not extract csrf-token meta tag after login for {$student['email']}.");
        }
        $sessionCsrf = html_entity_decode($metaMatch[1], ENT_QUOTES, 'UTF-8');

        $sessions[] = [
            'student' => $student,
            'cookie_file' => $cookieFile,
            'csrf_token' => $sessionCsrf,
        ];
    }
    echo "[AUTH]  All {$numStudents} students authenticated with active sessions & CSRF tokens.\n\n";

    // -----------------------------------------------------------------------
    // 4. Fire all 20 POST /api/bookings requests simultaneously via curl_multi
    // -----------------------------------------------------------------------
    echo "[FIRE]  Sending {$numStudents} simultaneous POST /api/bookings requests for slot #{$slotId}...\n";

    $mh = curl_multi_init();
    $handles = [];
    $payloadJson = json_encode(['slot_id' => $slotId], JSON_THROW_ON_ERROR);

    foreach ($sessions as $idx => $sess) {
        $ch = curl_init("{$baseUrl}/api/bookings");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payloadJson,
            CURLOPT_COOKIEFILE => $sess['cookie_file'],
            CURLOPT_COOKIEJAR => $sess['cookie_file'],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Requested-With: XMLHttpRequest',
                'X-CSRF-Token: ' . $sess['csrf_token'],
            ],
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$idx] = $ch;
    }

    $startTime = microtime(true);
    $running = null;
    do {
        $execStatus = curl_multi_exec($mh, $running);
        if ($running > 0 && $execStatus === CURLM_OK) {
            curl_multi_select($mh, 0.5);
        }
    } while ($running > 0 && $execStatus === CURLM_OK);
    $elapsedMs = (int) round((microtime(true) - $startTime) * 1000);

    $successCount = 0;
    $conflict409Count = 0;
    $otherCount = 0;
    $statusBreakdown = [];
    $winnerInfo = null;
    $otherDetails = [];

    foreach ($handles as $idx => $ch) {
        $rawBody = (string) curl_multi_getcontent($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        $decoded = json_decode($rawBody, true);
        $message = is_array($decoded) ? (string) ($decoded['message'] ?? '') : trim($rawBody);
        $student = $sessions[$idx]['student'];

        $statusBreakdown[$httpCode] = ($statusBreakdown[$httpCode] ?? 0) + 1;

        if (($httpCode === 200 || $httpCode === 201) && is_array($decoded) && !empty($decoded['success'])) {
            $successCount++;
            $winnerInfo = [
                'student_id' => $student['id'],
                'email' => $student['email'],
                'booking_id' => $decoded['data']['booking']['id'] ?? null,
                'message' => $message,
            ];
        } elseif ($httpCode === 409) {
            $conflict409Count++;
        } else {
            $otherCount++;
            $otherDetails[] = sprintf(
                '  - %s: HTTP %d (%s)',
                $student['email'],
                $httpCode,
                $curlErr !== '' ? $curlErr : ($message !== '' ? $message : 'empty body')
            );
        }

        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    // -----------------------------------------------------------------------
    // 5. Inspect final DB state of the target slot
    // -----------------------------------------------------------------------
    $slotCheck = $pdo->prepare('SELECT id, tutor_id, start_time, end_time, status FROM availability_slots WHERE id = ?');
    $slotCheck->execute([$slotId]);
    $finalSlot = $slotCheck->fetch();

    $bookingCheck = $pdo->prepare(
        'SELECT id, student_id, tutor_id, status, price, active_slot_id
         FROM bookings
         WHERE slot_id = ?
         ORDER BY id ASC'
    );
    $bookingCheck->execute([$slotId]);
    $slotBookings = $bookingCheck->fetchAll();

    $activeBookingCount = count(array_filter(
        $slotBookings,
        static fn(array $b): bool => $b['active_slot_id'] !== null
    ));

    // -----------------------------------------------------------------------
    // 6. Print results & PASS/FAIL verdict
    // -----------------------------------------------------------------------
    echo "\n=== Concurrency Results ({$elapsedMs} ms) ===\n";
    echo "Succeeded (HTTP 201) : {$successCount}\n";
    echo "Conflict  (HTTP 409) : {$conflict409Count}\n";
    echo "Other responses      : {$otherCount}\n";

    ksort($statusBreakdown);
    echo "HTTP Status Breakdown: ";
    $parts = [];
    foreach ($statusBreakdown as $code => $cnt) {
        $parts[] = "HTTP {$code} x{$cnt}";
    }
    echo implode(', ', $parts) . "\n";

    if ($winnerInfo !== null) {
        echo "Winning Student      : #{$winnerInfo['student_id']} ({$winnerInfo['email']}), Booking #{$winnerInfo['booking_id']}\n";
    }
    if (!empty($otherDetails)) {
        echo "Unexpected Responses :\n" . implode("\n", $otherDetails) . "\n";
    }

    echo "\n=== Final DB State of Slot #{$slotId} ===\n";
    echo "Slot Status          : " . ($finalSlot['status'] ?? 'NOT FOUND') . "\n";
    echo "Slot Time (UTC)      : " . ($finalSlot['start_time'] ?? '?') . " -> " . ($finalSlot['end_time'] ?? '?') . "\n";
    echo "Total Bookings Row(s): " . count($slotBookings) . "\n";
    echo "Active Slot Locks    : {$activeBookingCount}\n";
    foreach ($slotBookings as $b) {
        echo sprintf(
            "  Booking #%d | student_id=%d | status=%s | price=%.2f | active_slot_id=%s\n",
            (int) $b['id'],
            (int) $b['student_id'],
            (string) $b['status'],
            (float) $b['price'],
            $b['active_slot_id'] === null ? 'NULL' : (string) $b['active_slot_id']
        );
    }

    if ($shouldCleanup && $slotId !== null) {
        $pdo->prepare('DELETE FROM bookings WHERE slot_id = ?')->execute([$slotId]);
        $pdo->prepare('DELETE FROM availability_slots WHERE id = ?')->execute([$slotId]);
        echo "\n[CLEANUP] Removed test booking(s) and test slot #{$slotId}.\n";
    }

    $passed = ($successCount === 1)
        && ($conflict409Count === $numStudents - 1)
        && ($otherCount === 0)
        && (($finalSlot['status'] ?? '') === 'booked')
        && (count($slotBookings) === 1)
        && ($activeBookingCount === 1);

    echo "\n" . ($passed ? "VERDICT: PASS (exactly 1 booking succeeded, {$conflict409Count} received 409 Conflict)\n"
        : "VERDICT: FAIL (expected 1 success, " . ($numStudents - 1) . " conflicts, and 1 booked slot row)\n");

    exit($passed ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, "\n[ERROR] " . $e->getMessage() . "\n");
    exit(1);
} finally {
    foreach ($cookieFiles as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
