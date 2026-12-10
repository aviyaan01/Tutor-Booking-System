<?php
/**
 * Shared Checkout Polish & Edge-Case Verification Suite (CLI).
 *
 * Covers:
 * - Empty page load on /checkout/{courseId} and /subscribe/checkout/{id} (zero errors, no prefilled values, no name attrs, proper autocomplete/inputmode, no Demo mode / (Simulated), PAYMENT_TEST_NOTICE, .tc-money)
 * - Blocked checkout states: guest (401), wrong role (403), own course (403), already enrolled (200), already active subscription (200)
 * - Coupon validation: valid, invalid, expired
 * - Double-click / repeat pay idempotency & price tampering defense on both checkouts
 * - Receipt pages: check animation, receipt details, primary CTA + Download receipt print button
 *
 * Usage:
 *   php tutorconnect/tests/checkout_polish_test.php --base-url=http://localhost:8000
 */

declare(strict_types=1);

$baseUrl = 'http://localhost:8000';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    }
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/Database.php';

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

function httpReq(string $url, string $method = 'GET', ?string $cookieFile = null, array $headers = [], ?string $body = null): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $respBody = substr((string) $raw, $hdrSize);
    return [
        'status' => $status,
        'headers' => substr((string) $raw, 0, $hdrSize),
        'body' => $respBody,
        'json' => json_decode($respBody, true),
    ];
}

function loginAs(string $baseUrl, string $email, string $password): array
{
    $cookie = tempnam(sys_get_temp_dir(), 'tc_ck_');
    $loginPage = httpReq($baseUrl . '/login', 'GET', $cookie);
    preg_match('/name="_csrf"\s+value="([^"]+)"/', $loginPage['body'], $m);
    $csrf = $m[1] ?? '';

    httpReq($baseUrl . '/login', 'POST', $cookie, [
        'Content-Type: application/x-www-form-urlencoded',
    ], http_build_query([
        '_csrf' => $csrf,
        'email' => $email,
        'password' => $password,
    ]));

    $home = httpReq($baseUrl . '/', 'GET', $cookie);
    preg_match('/<meta name="csrf-token" content="([^"]+)"/', $home['body'], $m2);
    $csrfMeta = $m2[1] ?? $csrf;

    return ['cookie' => $cookie, 'csrf' => $csrfMeta];
}

echo "=== TutorConnect Shared Checkout Polish & Edge-Case Test Suite ===\n";

$pdo = \App\Core\Database::getConnection();

// Ensure test student Noah (id=9) is NOT enrolled in course 4 initially for clean checkout testing
$noahId = (int) $pdo->query("SELECT id FROM users WHERE email = 'noah@tutorconnect.local'")->fetchColumn();
$pdo->prepare("DELETE FROM lesson_progress WHERE student_id = ? AND lesson_id IN (SELECT id FROM lessons WHERE course_id = 4)")->execute([$noahId]);
$pdo->prepare("DELETE FROM payments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
$pdo->prepare("DELETE FROM enrollments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);

// Create temporary expired & valid test coupons for course 4
$expCode = 'EXPIRED_TEST_' . substr(bin2hex(random_bytes(3)), 0, 6);
$valCode = 'VALID_TEST_' . substr(bin2hex(random_bytes(3)), 0, 6);
$pdo->prepare("INSERT INTO coupons (code, type, value, course_id, max_uses, used_count, expires_at, active, created_by) VALUES (?, 'percent', 15.00, 4, 10, 0, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY), 1, 1)")->execute([$expCode]);
$pdo->prepare("INSERT INTO coupons (code, type, value, course_id, max_uses, used_count, expires_at, active, created_by) VALUES (?, 'percent', 10.00, 4, 10, 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 DAY), 1, 1)")->execute([$valCode]);

// Create a temporary pending_payment subscription for Noah with Tutor #5 (Jordan Lee) or Tutor #2 if needed
$planStmt = $pdo->prepare("SELECT id, tutor_id, price, classes_per_month, session_minutes FROM tutor_plans WHERE active = 1 ORDER BY id ASC LIMIT 1");
$planStmt->execute();
$plan = $planStmt->fetch();
$subTutorId = (int) ($plan['tutor_id'] ?? 2);
$subPlanId = (int) ($plan['id'] ?? 1);
$subPrice = (float) ($plan['price'] ?? 6000);
$subClasses = (int) ($plan['classes_per_month'] ?? 12);
$subMins = (int) ($plan['session_minutes'] ?? 60);

$insSub = $pdo->prepare("INSERT INTO subscriptions (student_id, tutor_id, plan_id, classes_total, classes_completed, price, session_minutes, start_date, end_date, status, reschedules_used) VALUES (?, ?, ?, ?, 0, ?, ?, DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), DATE_ADD(UTC_DATE(), INTERVAL 30 DAY), 'pending_payment', 0)");
$insSub->execute([$noahId, $subTutorId, $subPlanId, $subClasses, $subPrice, $subMins]);
$tempSubId = (int) $pdo->lastInsertId();

try {
    // 1. Blocked checkout states
    $guestCourse = httpReq($baseUrl . '/checkout/4');
    check('Guest GET /checkout/4 shows 401 friendly Login prompt (not raw redirect/error)',
        $guestCourse['status'] === 401
        && str_contains($guestCourse['body'], 'id="checkoutBlockedNotice"')
        && str_contains($guestCourse['body'], 'Log in to continue')
        && str_contains($guestCourse['body'], 'login?next=')
    );

    $guestSub = httpReq($baseUrl . '/subscribe/checkout/' . $tempSubId);
    check('Guest GET /subscribe/checkout/{id} shows 401 friendly Login prompt',
        $guestSub['status'] === 401
        && str_contains($guestSub['body'], 'id="checkoutBlockedNotice"')
        && str_contains($guestSub['body'], 'Log in to continue')
    );

    $tutorElena = loginAs($baseUrl, 'elena@tutorconnect.local', 'Password123'); // owns course 4
    $ownCourse = httpReq($baseUrl . '/checkout/4', 'GET', $tutorElena['cookie']);
    check('Owner GET /checkout/4 shows 403 friendly "This is your course" notice',
        $ownCourse['status'] === 403
        && str_contains($ownCourse['body'], 'id="checkoutBlockedNotice"')
        && str_contains($ownCourse['body'], 'This is your course')
        && str_contains($ownCourse['body'], 'Manage my course')
    );

    $wrongRoleCourse = httpReq($baseUrl . '/checkout/3', 'GET', $tutorElena['cookie']);
    check('Wrong role (tutor) GET /checkout/3 shows 403 "Only students can enroll"',
        $wrongRoleCourse['status'] === 403
        && str_contains($wrongRoleCourse['body'], 'Only students can enroll')
        && str_contains($wrongRoleCourse['body'], 'Go to my dashboard')
    );

    $studentNoyon = loginAs($baseUrl, 'noyon@tutorconnect.local', 'Password123'); // enrolled in course 3
    $alreadyEnrolled = httpReq($baseUrl . '/checkout/3', 'GET', $studentNoyon['cookie']);
    check('Already enrolled GET /checkout/3 shows friendly "already enrolled" card',
        $alreadyEnrolled['status'] === 200
        && str_contains($alreadyEnrolled['body'], 'id="checkoutBlockedNotice"')
        && str_contains($alreadyEnrolled['body'], 'already enrolled')
        && str_contains($alreadyEnrolled['body'], 'Go to my course')
    );

    // 2. Empty page load checks for BOTH checkouts
    $studentNoah = loginAs($baseUrl, 'noah@tutorconnect.local', 'Password123');
    $coursePage = httpReq($baseUrl . '/checkout/4', 'GET', $studentNoah['cookie']);
    $subPage = httpReq($baseUrl . '/subscribe/checkout/' . $tempSubId, 'GET', $studentNoah['cookie']);

    foreach ([['Course checkout', $coursePage], ['Subscription checkout', $subPage]] as [$name, $res]) {
        $html = $res['body'];
        check("{$name}: returns 200 and loads shared checkout.js + checkoutForm",
            $res['status'] === 200
            && str_contains($html, 'id="checkoutForm"')
            && str_contains($html, 'assets/js/checkout.js')
        );
        check("{$name}: zero .is-invalid and zero .is-visible errors on initial load",
            !str_contains($html, 'is-invalid')
            && !str_contains($html, 'is-visible')
        );
        check("{$name}: card inputs have NO name attribute, empty value, and proper autocomplete/inputmode",
            str_contains($html, 'id="ccName"')
            && str_contains($html, 'autocomplete="cc-name"')
            && str_contains($html, 'autocomplete="cc-number"')
            && str_contains($html, 'autocomplete="cc-exp"')
            && str_contains($html, 'autocomplete="cc-csc"')
            && str_contains($html, 'inputmode="numeric"')
            && !preg_match('/<input[^>]+id="cc(?:Name|Number|Exp|Cvc)"[^>]+(?:name|value)=/i', $html)
        );
        check("{$name}: no Demo mode badge or (Simulated) text; has radio group, badges, fieldsets, summary method, wallet overlay & PAYMENT_TEST_NOTICE",
            stripos($html, 'Demo mode') === false
            && stripos($html, '(Simulated)') === false
            && str_contains($html, 'role="radiogroup"')
            && str_contains($html, 'aria-label="Payment method"')
            && str_contains($html, 'tc-method-radio')
            && str_contains($html, 'tc-pm-badge-bkash')
            && str_contains($html, 'tc-pm-badge-rocket')
            && str_contains($html, 'tc-pm-badge-upay')
            && str_contains($html, 'id="summaryPaymentMethod"')
            && str_contains($html, 'id="walletWaitOverlay"')
            && str_contains($html, 'id="walletWaitCancelBtn"')
            && str_contains($html, 'We confirm the payment and unlock access.')
            && !preg_match('/\b(pin|otp)\b.{0,20}<input/i', $html)
            && str_contains($html, 'bi-lock-fill')
            && str_contains($html, 'tc-trust-row')
            && str_contains($html, 'tc-money')
            && str_contains($html, 'Test mode: no real money is charged.')
            && str_contains($html, 'id="orderSummaryBody"')
        );
    }

    check('Course checkout has collapsed "Have a coupon?" toggle & no platform fee=0 row',
        str_contains($coursePage['body'], 'id="couponCollapse"')
        && str_contains($coursePage['body'], 'Have a coupon?')
        && !str_contains($coursePage['body'], 'Platform fee')
    );

    // 3. Coupon valid / invalid / expired
    $noahHeaders = [
        'Content-Type: application/json',
        'Accept: application/json',
        'X-CSRF-Token: ' . $studentNoah['csrf'],
    ];
    $cValid = httpReq($baseUrl . '/api/checkout/4/coupon', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['code' => $valCode]));
    $cInvalid = httpReq($baseUrl . '/api/checkout/4/coupon', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['code' => 'NOPE9999']));
    $cExpired = httpReq($baseUrl . '/api/checkout/4/coupon', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['code' => $expCode]));

    check('Coupon API accepts valid coupon, rejects invalid & expired coupons with 422',
        $cValid['status'] === 200 && !empty($cValid['json']['success'])
        && $cInvalid['status'] === 422 && empty($cInvalid['json']['success'])
        && $cExpired['status'] === 422 && empty($cExpired['json']['success'])
    );

    // 3b. Payment method validation & wallet checkout tests (including DevTools tampering to "paypal")
    $badMethodCourse = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'paypal', 'wallet_number' => '01711223344']));
    check('Course pay rejects tampered method "paypal" (422)',
        $badMethodCourse['status'] === 422 && empty($badMethodCourse['json']['success'])
    );

    $badWalletCourse = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'bkash', 'wallet_number' => '01212345678']));
    check('Course pay rejects invalid bKash wallet number (422) without echoing full number',
        $badWalletCourse['status'] === 422
        && empty($badWalletCourse['json']['success'])
        && !str_contains($badWalletCourse['body'], '01212345678')
    );

    $badMethodSub = httpReq($baseUrl . '/api/subscriptions/' . $tempSubId . '/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'nagad', 'wallet_number' => '01711223344']));
    check('Subscription pay rejects unknown payment method (422)',
        $badMethodSub['status'] === 422 && empty($badMethodSub['json']['success'])
    );

    $badWalletSub = httpReq($baseUrl . '/api/subscriptions/' . $tempSubId . '/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'upay', 'wallet_number' => '017123456789']));
    check('Subscription pay rejects 12-digit number for Upay (422)',
        $badWalletSub['status'] === 422 && empty($badWalletSub['json']['success'])
    );

    // 4. Double-click pay (via bKash + repeat with different method) & price tampering on Course checkout
    $secretCourseWallet = '+88 01799-888789';
    $p1 = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode([
        'coupon_code' => $valCode,
        'price' => 0.01,
        'method' => 'bkash',
        'wallet_number' => $secretCourseWallet,
    ]));
    $p2 = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode([
        'coupon_code' => $valCode,
        'price' => 0.01,
        'method' => 'rocket',
        'wallet_number' => '01811223344',
    ]));
    $enrCountStmt = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND course_id = 4");
    $enrCountStmt->execute([$noahId]);
    $enrCount = (int) $enrCountStmt->fetchColumn();
    $payRowStmt = $pdo->prepare("SELECT method, account_hint, reference FROM payments WHERE student_id = ? AND course_id = 4 AND status = 'paid' ORDER BY id DESC LIMIT 1");
    $payRowStmt->execute([$noahId]);
    $coursePayRow = $payRowStmt->fetch();
    $course4Price = (float) $pdo->query("SELECT price FROM courses WHERE id = 4")->fetchColumn();
    $expectedCoursePaid = round($course4Price * 0.90, 2);

    check('Course wallet pay saves bKash ***789 + 10-char tx ref, ignores price=0.01, and repeat with different method does not duplicate',
        $p1['status'] === 200 && $p2['status'] === 200
        && $enrCount === 1
        && ($coursePayRow['method'] ?? '') === 'bkash'
        && ($coursePayRow['account_hint'] ?? '') === '***789'
        && preg_match('/^[A-Z0-9]{10}$/', (string) ($coursePayRow['reference'] ?? '')) === 1
        && ($p2['json']['data']['method'] ?? '') === 'bkash'
        && (int) ($p1['json']['data']['enrollment_id'] ?? 0) === (int) ($p2['json']['data']['enrollment_id'] ?? -1)
        && abs((float) ($p1['json']['data']['amount'] ?? -1) - $expectedCoursePaid) < 0.01
        && !str_contains($p1['body'], '01799888789')
    );

    // 5. Course success page + receipt + Download receipt button + "Paid with bKash ***789"
    $cSuccess = httpReq($baseUrl . '/checkout/4/success', 'GET', $studentNoah['cookie']);
    check('Course success page renders check animation, Paid with bKash ***789, Start learning & Download receipt',
        $cSuccess['status'] === 200
        && str_contains($cSuccess['body'], 'tc-check-anim')
        && str_contains($cSuccess['body'], 'Paid with bKash ***789')
        && str_contains($cSuccess['body'], 'Start learning')
        && str_contains($cSuccess['body'], 'data-print-receipt')
        && str_contains($cSuccess['body'], 'Download receipt')
        && str_contains($cSuccess['body'], 'tc-money')
        && !str_contains($cSuccess['body'], '01799888789')
    );

    // 6. Double-click pay (via 12-digit Rocket + repeat with card) & price tampering on Subscription checkout
    $sp1 = httpReq($baseUrl . '/api/subscriptions/' . $tempSubId . '/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode([
        'price' => 0.01,
        'method' => 'rocket',
        'wallet_number' => '018554433221',
    ]));
    $sp2 = httpReq($baseUrl . '/api/subscriptions/' . $tempSubId . '/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode([
        'price' => 0.01,
        'method' => 'card',
    ]));
    $subPayCntStmt = $pdo->prepare("SELECT COUNT(*) FROM subscription_payments WHERE subscription_id = ?");
    $subPayCntStmt->execute([$tempSubId]);
    $subPayCnt = (int) $subPayCntStmt->fetchColumn();
    $subPayRowStmt = $pdo->prepare("SELECT method, account_hint, reference FROM subscription_payments WHERE subscription_id = ? LIMIT 1");
    $subPayRowStmt->execute([$tempSubId]);
    $subPayRow = $subPayRowStmt->fetch();

    check('Subscription 12-digit Rocket pay saves rocket ***221 + 10-char tx ref and repeat with card does not duplicate',
        $sp1['status'] === 200 && $sp2['status'] === 200
        && $subPayCnt === 1
        && ($subPayRow['method'] ?? '') === 'rocket'
        && ($subPayRow['account_hint'] ?? '') === '***221'
        && preg_match('/^[A-Z0-9]{10}$/', (string) ($subPayRow['reference'] ?? '')) === 1
        && !empty($sp2['json']['data']['already_paid'])
        && ($sp2['json']['data']['payment']['method'] ?? '') === 'rocket'
        && abs((float) ($sp1['json']['data']['payment']['amount'] ?? -1) - $subPrice) < 0.01
        && !str_contains($sp1['body'], '018554433221')
    );

    $sSuccess = httpReq($baseUrl . '/subscribe/checkout/' . $tempSubId . '/success', 'GET', $studentNoah['cookie']);
    check('Subscription success page renders check animation, Paid with Rocket ***221, View my subscription & Download receipt',
        $sSuccess['status'] === 200
        && str_contains($sSuccess['body'], 'tc-check-anim')
        && str_contains($sSuccess['body'], 'Paid with Rocket ***221')
        && str_contains($sSuccess['body'], 'View my subscription')
        && str_contains($sSuccess['body'], 'data-print-receipt')
        && str_contains($sSuccess['body'], 'Download receipt')
        && !str_contains($sSuccess['body'], '018554433221')
    );

    $alreadyActive = httpReq($baseUrl . '/subscribe/checkout/' . $tempSubId, 'GET', $studentNoah['cookie']);
    check('Already active subscription GET /subscribe/checkout/{id} shows friendly "already active" card',
        $alreadyActive['status'] === 200
        && str_contains($alreadyActive['body'], 'id="checkoutBlockedNotice"')
        && str_contains($alreadyActive['body'], 'This plan is already active')
        && str_contains($alreadyActive['body'], 'Open my subscription')
    );

    // 7. Verify Card & Upay also pay cleanly for both course and subscription, and full wallet numbers appear NOWHERE in DB or logs
    $upayWallet = '01977665544';
    $pdo->prepare("DELETE FROM payments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
    $pdo->prepare("DELETE FROM enrollments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
    $pUpay = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'upay', 'wallet_number' => $upayWallet]));
    $pdo->prepare("DELETE FROM payments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
    $pdo->prepare("DELETE FROM enrollments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
    $pCard = httpReq($baseUrl . '/api/checkout/4/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'card']));
    check('Course pay succeeds for Upay (***544) and Card',
        $pUpay['status'] === 200 && ($pUpay['json']['data']['method'] ?? '') === 'upay' && ($pUpay['json']['data']['account_hint'] ?? '') === '***544'
        && $pCard['status'] === 200 && ($pCard['json']['data']['method'] ?? '') === 'card' && ($pCard['json']['data']['account_hint'] ?? null) === null
    );

    $pdo->prepare("DELETE FROM subscription_payments WHERE subscription_id = ?")->execute([$tempSubId]);
    $pdo->prepare("UPDATE subscriptions SET status = 'pending_payment' WHERE id = ?")->execute([$tempSubId]);
    $sUpay = httpReq($baseUrl . '/api/subscriptions/' . $tempSubId . '/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'upay', 'wallet_number' => $upayWallet]));
    $pdo->prepare("DELETE FROM subscription_payments WHERE subscription_id = ?")->execute([$tempSubId]);
    $pdo->prepare("UPDATE subscriptions SET status = 'pending_payment' WHERE id = ?")->execute([$tempSubId]);
    $sCard = httpReq($baseUrl . '/api/subscriptions/' . $tempSubId . '/pay', 'POST', $studentNoah['cookie'], $noahHeaders, json_encode(['method' => 'card']));
    check('Subscription pay succeeds for Upay (***544) and Card',
        $sUpay['status'] === 200 && ($sUpay['json']['data']['payment']['method'] ?? '') === 'upay'
        && $sCard['status'] === 200 && ($sCard['json']['data']['payment']['method'] ?? '') === 'card'
    );

    // Grep DB & storage/logs for any full wallet numbers used in this test
    $secretNums = ['01799888789', '018554433221', '01977665544', '01212345678'];
    $leaked = false;
    $notifDump = implode("\n", $pdo->query("SELECT message FROM notifications ORDER BY id DESC LIMIT 40")->fetchAll(PDO::FETCH_COLUMN));
    $payDump = implode("\n", $pdo->query("SELECT CONCAT_WS('|', method, account_hint, reference) FROM payments ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN));
    $subPayDump = implode("\n", $pdo->query("SELECT CONCAT_WS('|', method, account_hint, reference) FROM subscription_payments ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN));
    $logDump = '';
    foreach (['mail.log', 'app.log', 'otp.log'] as $lf) {
        $lp = __DIR__ . '/../storage/logs/' . $lf;
        if (is_file($lp)) {
            $logDump .= "\n" . (string) file_get_contents($lp);
        }
    }
    foreach ($secretNums as $sec) {
        if (str_contains($notifDump, $sec) || str_contains($payDump, $sec) || str_contains($subPayDump, $sec) || str_contains($logDump, $sec)) {
            $leaked = true;
        }
    }
    check('Zero full wallet numbers stored in DB (payments, subscription_payments, notifications) or storage/logs', !$leaked);

    @unlink($tutorElena['cookie']);
    @unlink($studentNoyon['cookie']);
    @unlink($studentNoah['cookie']);
} finally {
    // Cleanup temporary test rows so DB stays clean
    $pdo->prepare("DELETE FROM subscription_payments WHERE subscription_id = ?")->execute([$tempSubId]);
    $pdo->prepare("DELETE FROM subscriptions WHERE id = ?")->execute([$tempSubId]);
    $pdo->prepare("DELETE FROM payments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
    $pdo->prepare("DELETE FROM enrollments WHERE student_id = ? AND course_id = 4")->execute([$noahId]);
    $pdo->prepare("DELETE FROM coupons WHERE code IN (?, ?)")->execute([$expCode, $valCode]);
}

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
