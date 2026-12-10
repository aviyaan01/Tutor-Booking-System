<?php
/**
 * CLI test suite for AI Foundation (AiClient::complete, AiGuard, /admin/ai).
 * Uses an injectable transport so no real API key or external network call is needed.
 * Run: php tests/ai_core_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Services/RateLimiter.php';
require_once __DIR__ . '/../app/Services/AiGuard.php';
require_once __DIR__ . '/../app/Services/AiClient.php';

use App\Core\Database;
use App\Services\AiClient;
use App\Services\AiGuard;
use App\Services\RateLimiter;

$passed = 0;
$failed = 0;

function coreCheck(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

$db = Database::getConnection();
$rateLimiter = new RateLimiter($db);
$feature = 'ai_core_test_' . bin2hex(random_bytes(4));
$fakeKey = 'sk-core-secret-' . bin2hex(random_bytes(5));
$ipA = '203.0.113.' . random_int(10, 80);
$ipB = '203.0.113.' . random_int(81, 160);
$ipC = '203.0.113.' . random_int(161, 220);

try {
    // 1. Disabled flag
    $disabledClient = new AiClient([
        'enabled' => false,
        'api_key' => $fakeKey,
    ], $db, $rateLimiter);
    $rDisabled = $disabledClient->complete([
        ['role' => 'user', 'content' => 'Hello'],
    ], ['feature' => $feature, 'client_ip' => $ipA]);
    coreCheck('Disabled flag returns fallback', $rDisabled['ok'] === false && $rDisabled['fallback'] === true && $rDisabled['error_code'] === 'ai_disabled');

    // 2. Timeout triggers 1 retry (2 total attempts) and maps safely
    $timeoutCalls = 0;
    $timeoutClient = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'timeout' => 5,
        'rate_per_min' => 10,
    ], $db, $rateLimiter, static function () use (&$timeoutCalls): array {
        $timeoutCalls++;
        return ['status' => 0, 'body' => '', 'error' => 'timeout'];
    });
    $rTimeout = $timeoutClient->complete([
        ['role' => 'user', 'content' => 'Hello'],
    ], ['feature' => $feature, 'client_ip' => $ipA]);
    coreCheck('Timeout retries once (2 attempts) and returns timeout fallback', $timeoutCalls === 2 && $rTimeout['ok'] === false && $rTimeout['error_code'] === 'timeout');

    // 3. 5xx retries once and succeeds when 2nd attempt returns 200
    $retry5xxCalls = 0;
    $retry5xxClient = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'max_output_tokens' => 250,
        'rate_per_min' => 10,
    ], $db, $rateLimiter, static function (string $endpoint, array $payload) use (&$retry5xxCalls): array {
        $retry5xxCalls++;
        if ($retry5xxCalls === 1) {
            return ['status' => 502, 'body' => 'Upstream gateway secret trace'];
        }
        return [
            'status' => 200,
            'body' => json_encode(['choices' => [['message' => ['content' => 'Recovered ok']]]]),
        ];
    });
    $r5xx = $retry5xxClient->complete([
        ['role' => 'user', 'content' => 'Test retry'],
    ], ['feature' => $feature, 'client_ip' => $ipA, 'max_tokens' => 9999]);
    coreCheck('5xx retries once and recovers on 200', $retry5xxCalls === 2 && $r5xx['ok'] === true && $r5xx['content'] === 'Recovered ok');

    // 4. JSON-mode fallback (supports_response_format=false) + tolerant extractor + invalid JSON
    $capturedPayload = null;
    $tolerantClient = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'supports_response_format' => false,
        'rate_per_min' => 10,
    ], $db, $rateLimiter, static function (string $endpoint, array $payload) use (&$capturedPayload): array {
        $capturedPayload = $payload;
        return [
            'status' => 200,
            'body' => json_encode([
                'choices' => [[
                    'message' => [
                        'content' => "Sure! Here is the JSON:\n```json\n{\"subject\":\"Math\",\"level\":\"HSC\"}\n```",
                    ],
                ]],
            ]),
        ];
    });
    $rTolerant = $tolerantClient->complete([
        ['role' => 'user', 'content' => "Find\x00\x07 " . str_repeat('x', 600)],
    ], ['feature' => $feature, 'client_ip' => $ipB, 'json_mode' => true, 'max_tokens' => 999]);
    $sysContent = (string) ($capturedPayload['messages'][0]['content'] ?? '');
    $usrContent = (string) ($capturedPayload['messages'][1]['content'] ?? '');
    coreCheck(
        'Provider without response_format omits response_format and appends JSON-only prompt',
        !isset($capturedPayload['response_format']) && str_contains($sysContent, 'Reply with JSON only')
    );
    coreCheck(
        'Tolerant JSON extractor parses fenced JSON',
        $rTolerant['ok'] === true && ($rTolerant['data']['subject'] ?? '') === 'Math'
    );
    coreCheck(
        'AiGuard strips control chars and clamps user input to 500 chars',
        !str_contains($usrContent, "\x00") && mb_strlen($usrContent, 'UTF-8') === 500
    );

    $badJsonClient = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'rate_per_min' => 10,
    ], $db, $rateLimiter, static fn (): array => [
        'status' => 200,
        'body' => json_encode(['choices' => [['message' => ['content' => 'totally not json at all']]]]),
    ]);
    $rBadJson = $badJsonClient->complete([
        ['role' => 'user', 'content' => 'JSON please'],
    ], ['feature' => $feature, 'client_ip' => $ipB, 'json_mode' => true]);
    coreCheck('Invalid JSON returns invalid_json fallback', $rBadJson['ok'] === false && $rBadJson['error_code'] === 'invalid_json');

    // 5. HTTP 429 safe error mapping (never leaks provider body or key)
    $client429 = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'rate_per_min' => 10,
    ], $db, $rateLimiter, static fn (): array => [
        'status' => 429,
        'body' => 'PROVIDER_INTERNAL_TRACE: key=' . 'sk-leak',
    ]);
    $r429 = $client429->complete([
        ['role' => 'user', 'content' => 'Hello'],
    ], ['feature' => $feature, 'client_ip' => $ipB]);
    coreCheck(
        'HTTP 429 maps to provider_rate_limited without leaking provider body',
        $r429['ok'] === false
        && $r429['error_code'] === 'provider_rate_limited'
        && !str_contains($r429['message'], 'PROVIDER_INTERNAL_TRACE')
        && !str_contains($r429['message'], $fakeKey)
    );

    // 6. Rate limit (per-user & global)
    $rateLimiter->clear('ai:min:user:999991');
    $rateLimiter->clear('ai:hr:user:999991');
    $guard = new AiGuard(['rate_per_min' => 2, 'rate_per_hour' => 5, 'global_rate_per_min' => 100], $db, $rateLimiter);
    $rl1 = $guard->checkRateLimit(999991, $ipC, true);
    $rl2 = $guard->checkRateLimit(999991, $ipC, true);
    $rl3 = $guard->checkRateLimit(999991, $ipC, true);
    coreCheck('AiGuard per-user rate limit blocks 3rd request when max=2/min', $rl1['allowed'] && $rl2['allowed'] && !$rl3['allowed'] && $rl3['error_code'] === 'rate_limited');

    $rateLimiter->clear('ai:global:min');
    $globalGuard = new AiGuard(['rate_per_min' => 50, 'rate_per_hour' => 50, 'global_rate_per_min' => 1], $db, $rateLimiter);
    $g1 = $globalGuard->checkRateLimit(999992, $ipC, true);
    $g2 = $globalGuard->checkRateLimit(999993, $ipC, true);
    coreCheck('AiGuard global rate limit blocks across users when global max=1/min', $g1['allowed'] && !$g2['allowed'] && $g2['error_code'] === 'global_rate_limited');

    // 7. Daily budget exceeded
    $budgetClient = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'daily_budget_requests' => 1,
        'rate_per_min' => 10,
    ], $db, $rateLimiter, static fn (): array => [
        'status' => 200,
        'body' => json_encode(['choices' => [['message' => ['content' => 'ok']]]]),
    ]);
    $rBudget = $budgetClient->complete([
        ['role' => 'user', 'content' => 'Budget check'],
    ], ['feature' => $feature, 'client_ip' => $ipC]);
    coreCheck('Daily budget exceeded blocks call cleanly', $rBudget['ok'] === false && $rBudget['error_code'] === 'daily_budget_exceeded');
} finally {
    $del = $db->prepare('DELETE FROM ai_requests WHERE feature = ?');
    $del->execute([$feature]);

    foreach ([$ipA, $ipB, $ipC] as $ip) {
        $rateLimiter->clear('ai:min:ip:' . $ip);
        $rateLimiter->clear('ai:hr:ip:' . $ip);
    }
    foreach ([999991, 999992, 999993] as $uid) {
        $rateLimiter->clear('ai:min:user:' . $uid);
        $rateLimiter->clear('ai:hr:user:' . $uid);
    }
    $rateLimiter->clear('ai:global:min');
}

// 8. Check /admin/ai route access control (logged out -> redirect to login)
$ch = curl_init('http://localhost:8000/admin/ai');
if ($ch !== false) {
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 5,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    coreCheck('GET /admin/ai redirects logged-out user (302)', $code === 302 && str_contains((string) $resp, '/login'));
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
