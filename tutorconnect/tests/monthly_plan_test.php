<?php
/**
 * Monthly Plans, Subscriptions & Pre-Sales Messaging Security/Integration Test Suite (CLI).
 *
 * Tests:
 * 1. Logged-out access (401/302)
 * 2. Wrong role (403)
 * 3. Wrong owner (403)
 * 4. CSRF missing (419)
 * 5. Price tampering at payment (DB price enforced)
 * 6. Double pay idempotency (200, 1 payment row)
 * 7. Parallel reservation conflict (10-way concurrency test: 1 succeeds, 9 fail with 409)
 * 8. Reschedule limit (max 2 enforced -> 422)
 * 9. Cancel refund math (price / classes_total * remaining_classes, reason required)
 * 10. Message from non-participant (403)
 * 11. Chat rate limit (20/min -> 429 on 21st)
 *
 * Usage:
 *   php tutorconnect/tests/monthly_plan_test.php --base-url=http://localhost:8000
 */

declare(strict_types=1);

$baseUrl = 'http://localhost:8000';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    }
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Env.php';
\App\Core\Env::load($rootDir . '/.env');
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . $rel . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\Database;
use App\Models\Availability;
use App\Models\TutorPlan;

$passed = 0;
$failed = 0;

function check(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function httpReq(string $method, string $url, string $cookieFile, array|string|null $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : $body);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'status' => $status,
        'headers' => substr((string) $raw, 0, $hdrSize),
        'body' => substr((string) $raw, $hdrSize),
    ];
}

function extractCsrf(string $html): string
{
    if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/name="_csrf"\s+value="([^"]+)"/i', $html, $m)) {
        return $m[1];
    }
    return '';
}

function loginAs(string $baseUrl, string $email, string $password, string $cookieFile): string
{
    $get = httpReq('GET', $baseUrl . '/login', $cookieFile);
    httpReq('POST', $baseUrl . '/login', $cookieFile, [
        '_csrf' => extractCsrf($get['body']),
        'email' => $email,
        'password' => $password,
    ]);
    $home = httpReq('GET', $baseUrl . '/', $cookieFile);
    return extractCsrf($home['body']);
}

echo "=== TutorConnect Monthly Plan & Messaging Security Test Suite ===\n";

$cookieAnon = tempnam(sys_get_temp_dir(), 'tc_mp_a_');
$cookieLiam = tempnam(sys_get_temp_dir(), 'tc_mp_l_');
$cookieNoah = tempnam(sys_get_temp_dir(), 'tc_mp_n_');
$cookieMaya = tempnam(sys_get_temp_dir(), 'tc_mp_m_');

$pdo = Database::getConnection();
$cleanupSubIds = [];
$cleanupSlotIds = [];
$cleanupConvId = 0;
$notifCutoff = date('Y-m-d H:i:s');

try {
    $planModel = new TutorPlan($pdo);
    $plan12 = null;
    foreach ($planModel->getForTutor(2, true) as $p) {
        if ((int) $p['classes_per_month'] === 12) {
            $plan12 = $p;
            break;
        }
    }
    check('Tutor #2 has active 12-class plan', $plan12 !== null);

    $tzDhaka = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
    $startDate = (new DateTimeImmutable('today', $tzDhaka))->modify('+24 days')->format('Y-m-d');
    $createPayload = json_encode([
        'tutor_id' => 2,
        'plan_id' => (int) $plan12['id'],
        'days' => [6, 1, 3],
        'times' => ['19:00', '19:00', '19:00'],
        'start_date' => $startDate,
    ]);

    // 1. Logged-out access
    $anonLogin = httpReq('GET', $baseUrl . '/login', $cookieAnon);
    $anonCsrf = extractCsrf($anonLogin['body']);
    check('Logged-out GET /tutor/plans redirects (302)', httpReq('GET', $baseUrl . '/tutor/plans', $cookieAnon)['status'] === 302);
    check('Logged-out GET /student/subscriptions redirects (302)', httpReq('GET', $baseUrl . '/student/subscriptions', $cookieAnon)['status'] === 302);
    check('Logged-out GET /tutor/subscriptions redirects (302)', httpReq('GET', $baseUrl . '/tutor/subscriptions', $cookieAnon)['status'] === 302);
    check('Logged-out POST /api/subscriptions returns 401', httpReq('POST', $baseUrl . '/api/subscriptions', $cookieAnon, $createPayload, ['Content-Type: application/json', 'X-CSRF-Token: ' . $anonCsrf])['status'] === 401);

    // Log in test accounts
    $csrfLiam = loginAs($baseUrl, 'liam@tutorconnect.local', 'Password123', $cookieLiam);
    $csrfNoah = loginAs($baseUrl, 'noah@tutorconnect.local', 'Password123', $cookieNoah);
    $csrfMaya = loginAs($baseUrl, 'maya@tutorconnect.local', 'Password123', $cookieMaya);

    // 2. Wrong role
    check('Wrong role: student GET /tutor/plans returns 403', httpReq('GET', $baseUrl . '/tutor/plans', $cookieLiam)['status'] === 403);
    check('Wrong role: tutor POST /api/subscriptions returns 403', httpReq('POST', $baseUrl . '/api/subscriptions', $cookieMaya, $createPayload, ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfMaya])['status'] === 403);
    check('Wrong role: student GET /tutor/subscriptions returns 403', httpReq('GET', $baseUrl . '/tutor/subscriptions', $cookieLiam)['status'] === 403);

    // 3. Missing CSRF
    check('Missing CSRF on POST /api/subscriptions returns 419', httpReq('POST', $baseUrl . '/api/subscriptions', $cookieLiam, $createPayload, ['Content-Type: application/json'])['status'] === 419);

    // Create pending subscription as Liam (#8)
    $rCreate = httpReq('POST', $baseUrl . '/api/subscriptions', $cookieLiam, $createPayload, ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $subId = (int) (json_decode($rCreate['body'], true)['data']['subscription_id'] ?? 0);
    if ($subId > 0) $cleanupSubIds[] = $subId;
    check('Student creates pending_payment subscription (201)', $rCreate['status'] === 201 && $subId > 0, $rCreate['body']);

    // 4. Wrong owner
    check('Wrong owner: Noah GET /subscribe/checkout/{id} returns 403', httpReq('GET', $baseUrl . "/subscribe/checkout/{$subId}", $cookieNoah)['status'] === 403);
    check('Wrong owner: Noah POST /api/subscriptions/{id}/pay returns 403', httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/pay", $cookieNoah, json_encode([]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfNoah])['status'] === 403);
    check('Missing CSRF on POST /api/subscriptions/{id}/pay returns 419', httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/pay", $cookieLiam, json_encode([]), ['Content-Type: application/json'])['status'] === 419);

    // 5. Price tampering at payment (send amount=1, price=1 -> DB price enforced!)
    $rPayTamper = httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/pay", $cookieLiam, json_encode([
        'amount' => 1.00,
        'price' => 1.00,
    ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $jPay1 = json_decode($rPayTamper['body'], true);
    $paidAmt = (float) ($jPay1['data']['payment']['amount'] ?? 0);
    check('Price tampering ignored at payment: charged exact DB price (' . $plan12['price'] . ')',
        $rPayTamper['status'] === 200 && $paidAmt === (float) $plan12['price'],
        "paid={$paidAmt} expected={$plan12['price']}"
    );

    // 6. Double pay idempotency
    $rPay2 = httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/pay", $cookieLiam, json_encode([]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $jPay2 = json_decode($rPay2['body'], true);
    $payCount = (int) $pdo->query("SELECT COUNT(*) FROM subscription_payments WHERE subscription_id = {$subId}")->fetchColumn();
    check('Double pay is idempotent (200, already_paid=true, exactly 1 payment row)',
        $rPay2['status'] === 200 && !empty($jPay2['data']['already_paid']) && $payCount === 1
    );

    // Wrong role on complete session (student trying to mark completed -> 403)
    $bStmt = $pdo->prepare("SELECT id, slot_id FROM bookings WHERE subscription_id = ? ORDER BY id ASC");
    $bStmt->execute([$subId]);
    $bookings = $bStmt->fetchAll();
    $bid1 = (int) $bookings[0]['id'];
    check('Wrong role: student cannot mark class completed (403)',
        httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/sessions/{$bid1}/complete", $cookieLiam, json_encode([]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam])['status'] === 403
    );

    // 7. Parallel reservation conflict (10-way concurrency test)
    $concCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/subscription_concurrency_test.php');
    $concOut = [];
    $concExit = 1;
    exec($concCmd, $concOut, $concExit);
    check('10-way parallel reservation conflict test passes (1 succeeds, 9 get 409)',
        $concExit === 0 && str_contains(implode("\n", $concOut), 'Succeeded (201): 1 | Conflicts (409): 9'),
        implode(' | ', $concOut)
    );

    // 8. Reschedule limit (max 2 per subscription)
    $subRow = $pdo->query("SELECT start_date, end_date FROM subscriptions WHERE id = {$subId}")->fetch();
    $openDate = null;
    $cur = new DateTimeImmutable($subRow['start_date'], $tzDhaka);
    $endObj = new DateTimeImmutable($subRow['end_date'], $tzDhaka);
    while ($cur <= $endObj) {
        if (in_array((int) $cur->format('N'), [6, 1, 3], true)) {
            $openDate = $cur->format('Y-m-d');
            break;
        }
        $cur = $cur->modify('+1 day');
    }
    $cleanupSlotIds[] = (int) $bookings[0]['slot_id'];
    $rRes1 = httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/sessions/{$bid1}/reschedule", $cookieLiam, json_encode([
        'date' => $openDate, 'start_time' => '20:00',
    ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    check('Valid single-class reschedule succeeds (200)', $rRes1['status'] === 200, $rRes1['body']);

    $pdo->prepare("UPDATE subscriptions SET reschedules_used = 2 WHERE id = ?")->execute([$subId]);
    $rResLimit = httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/sessions/{$bid1}/reschedule", $cookieLiam, json_encode([
        'date' => $openDate, 'start_time' => '17:00',
    ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    check('Reschedule limit enforced when reschedules_used=2 (422)', $rResLimit['status'] === 422, 'got ' . $rResLimit['status']);

    // 9. Cancel refund math + wrong owner + missing CSRF
    check('Wrong owner: Noah cannot cancel Liam\'s subscription (403)',
        httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/cancel", $cookieNoah, json_encode(['reason' => 'Not my plan']), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfNoah])['status'] === 403
    );
    check('Missing CSRF on POST /api/subscriptions/{id}/cancel returns 419',
        httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/cancel", $cookieLiam, json_encode(['reason' => 'Moving abroad']), ['Content-Type: application/json'])['status'] === 419
    );

    // Mark 3 classes completed so 9 remain -> refund = round((price / 12) * 9, 2)
    for ($i = 0; $i < 3; $i++) {
        $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?")->execute([(int) $bookings[$i]['id']]);
    }
    $rCancel = httpReq('POST', $baseUrl . "/api/subscriptions/{$subId}/cancel", $cookieLiam, json_encode([
        'reason' => 'Relocating to another city',
    ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $jCancel = json_decode($rCancel['body'], true);
    $expectedRefund = round(((float) $plan12['price'] / 12) * 9, 2);
    check('Cancel refund math exact: price/12 * 9 = ' . $expectedRefund,
        $rCancel['status'] === 200
        && (int) ($jCancel['data']['remaining_classes'] ?? 0) === 9
        && (float) ($jCancel['data']['simulated_refund'] ?? 0) === $expectedRefund,
        $rCancel['body']
    );

    // 10. Message from a non-participant (403)
    $pdo->prepare("INSERT INTO conversations (student_id, tutor_id) VALUES (8, 2) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)")->execute();
    $cleanupConvId = (int) $pdo->lastInsertId();
    if ($cleanupConvId <= 0) {
        $cleanupConvId = (int) $pdo->query("SELECT id FROM conversations WHERE student_id = 8 AND tutor_id = 2 LIMIT 1")->fetchColumn();
    }
    check('Non-participant (Noah) GET /api/messages/{convId} returns 403',
        httpReq('GET', $baseUrl . "/api/messages/{$cleanupConvId}?after=0", $cookieNoah)['status'] === 403
    );
    check('Non-participant (Noah) POST /api/messages/{convId} returns 403',
        httpReq('POST', $baseUrl . "/api/messages/{$cleanupConvId}", $cookieNoah, json_encode(['body' => 'Intruder']), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfNoah])['status'] === 403
    );

    // 11. Chat rate limit (20/min -> 429 on 21st)
    (new \App\Services\RateLimiter($pdo))->clear('chat:msg:8');
    $hit429 = false;
    for ($i = 1; $i <= 21; $i++) {
        $rMsg = httpReq('POST', $baseUrl . "/api/messages/{$cleanupConvId}", $cookieLiam, json_encode([
            'body' => "Rate limit test message #{$i}",
        ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
        if ($rMsg['status'] === 429) {
            $hit429 = true;
            break;
        }
    }
    check('Chat rate limit (20/min) returns 429 on burst', $hit429);

    // 12. Regression & Actionable Error Code Contract Tests
    $appJsSrc = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');
    check('Regression: app.js apiFetch auto-serializes plain object body via JSON.stringify',
        str_contains($appJsSrc, "typeof fetchOpts.body === 'object'")
        && str_contains($appJsSrc, 'JSON.stringify(fetchOpts.body)')
    );

    // Malformed "[object Object]" body (exact original failing payload) -> structured error_code, never raw ID message
    $rBadBody = httpReq('POST', $baseUrl . '/api/subscriptions', $cookieLiam, '[object Object]', ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $jBadBody = json_decode($rBadBody['body'], true);
    check('Regression: "[object Object]" body returns structured error_code (never raw "Invalid student, tutor, or plan ID.")',
        $rBadBody['status'] === 404
        && ($jBadBody['data']['error_code'] ?? '') === 'tutor_not_bookable'
        && !str_contains((string) ($jBadBody['message'] ?? ''), 'Invalid student, tutor, or plan ID')
    );

    // Structured error_code checks
    $rAnonErr = httpReq('POST', $baseUrl . '/api/subscriptions', $cookieAnon, $createPayload, ['Content-Type: application/json', 'X-CSRF-Token: ' . $anonCsrf]);
    $jAnonErr = json_decode($rAnonErr['body'], true);
    check('Error code not_logged_in (401) returns login action_url & action_label',
        $rAnonErr['status'] === 401
        && ($jAnonErr['data']['error_code'] ?? '') === 'not_logged_in'
        && str_contains((string) ($jAnonErr['data']['action_url'] ?? ''), '/login?next=')
    );

    $rOwnErr = httpReq('POST', $baseUrl . '/api/subscriptions', $cookieMaya, $createPayload, ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfMaya]);
    $jOwnErr = json_decode($rOwnErr['body'], true);
    check('Error code own_profile (403) returns Edit plans action_url',
        $rOwnErr['status'] === 403
        && ($jOwnErr['data']['error_code'] ?? '') === 'own_profile'
        && str_contains((string) ($jOwnErr['data']['action_url'] ?? ''), '/tutor/plans')
    );

    $rOwnPage = httpReq('GET', $baseUrl . '/tutors/2', $cookieMaya);
    check('Own profile /tutors/2 hides subscription stepper and shows "This is your profile" + "Edit plans"',
        $rOwnPage['status'] === 200
        && str_contains($rOwnPage['body'], 'id="ownProfilePlanNotice"')
        && str_contains($rOwnPage['body'], 'This is your profile')
        && str_contains($rOwnPage['body'], 'Edit plans')
        && !str_contains($rOwnPage['body'], 'id="monthlyPlanCard"')
    );

    $rPlanMissing = httpReq('POST', $baseUrl . '/api/subscriptions', $cookieLiam, json_encode([
        'tutor_id' => 2,
        'plan_id' => 999999,
        'days' => [6, 1, 3],
        'times' => ['19:00', '19:00', '19:00'],
        'start_date' => $startDate,
    ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $jPlanMissing = json_decode($rPlanMissing['body'], true);
    check('Error code plan_not_found (404) returns Choose another plan action_label',
        $rPlanMissing['status'] === 404
        && ($jPlanMissing['data']['error_code'] ?? '') === 'plan_not_found'
        && ($jPlanMissing['data']['action_label'] ?? '') === 'Choose another plan'
    );

    $rValDays = httpReq('POST', $baseUrl . '/api/subscriptions', $cookieLiam, json_encode([
        'tutor_id' => 2,
        'plan_id' => (int) $plan12['id'],
        'days' => [6],
        'times' => ['19:00'],
        'start_date' => $startDate,
    ]), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfLiam]);
    $jValDays = json_decode($rValDays['body'], true);
    check('Error code validation_error (422) returns focus_field=days & Fix this action_label',
        $rValDays['status'] === 422
        && ($jValDays['data']['error_code'] ?? '') === 'validation_error'
        && ($jValDays['data']['focus_field'] ?? '') === 'days'
        && ($jValDays['data']['action_label'] ?? '') === 'Fix this'
    );
} finally {
    // Clean up all temporary test rows
    (new \App\Services\RateLimiter($pdo))->clear('chat:msg:8');
    if ($cleanupConvId > 0) {
        $pdo->prepare("DELETE FROM messages WHERE conversation_id = ? AND body LIKE 'Rate limit test message #%'")->execute([$cleanupConvId]);
    }
    foreach ($cleanupSubIds as $sid) {
        $sStmt = $pdo->prepare('SELECT slot_id FROM bookings WHERE subscription_id = ?');
        $sStmt->execute([$sid]);
        $slIds = $sStmt->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM subscription_payments WHERE subscription_id = ?')->execute([$sid]);
        $pdo->prepare('DELETE FROM bookings WHERE subscription_id = ?')->execute([$sid]);
        $pdo->prepare('DELETE FROM subscriptions WHERE id = ?')->execute([$sid]);
        foreach ($slIds as $slId) {
            $pdo->prepare('DELETE FROM availability_slots WHERE id = ?')->execute([(int) $slId]);
        }
    }
    foreach ($cleanupSlotIds as $slId) {
        $pdo->prepare('DELETE FROM availability_slots WHERE id = ?')->execute([$slId]);
    }
    $pdo->prepare("DELETE FROM notifications WHERE created_at >= ?")->execute([$notifCutoff]);
    foreach ([$cookieAnon, $cookieLiam, $cookieNoah, $cookieMaya] as $f) {
        if ($f && is_file($f)) @unlink($f);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
