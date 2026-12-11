<?php
/**
 * CLI tests for AI finder diagnostics, error_code mapping, silent invalid_json retry,
 * guaranteed tutor fallback results, and live HTTP /api/ai/tutor-search + /admin/ai/test.
 * Run: php tests/ai_finder_diagnostics_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Model.php';
require_once __DIR__ . '/../app/Models/Subject.php';
require_once __DIR__ . '/../app/Models/TutorProfile.php';
require_once __DIR__ . '/../app/Models/Availability.php';
require_once __DIR__ . '/../app/Models/Favorite.php';
require_once __DIR__ . '/../app/Services/RateLimiter.php';
require_once __DIR__ . '/../app/Services/VerificationStatus.php';
require_once __DIR__ . '/../app/Services/AiGuard.php';
require_once __DIR__ . '/../app/Services/AiClient.php';
require_once __DIR__ . '/../app/Services/AiTutorSearchService.php';

use App\Core\Database;
use App\Services\AiClient;
use App\Services\AiTutorSearchService;
use App\Services\RateLimiter;

$passed = 0;
$failed = 0;

function diagCheck(string $label, bool $condition, string $detail = ''): void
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
$fakeKey = 'sk-diag-test-' . bin2hex(random_bytes(4));
$testIp = '198.51.100.' . random_int(140, 220);

try {
    // 1. AI off -> friendly message + tutors returned
    $offSvc = new AiTutorSearchService(new AiClient(['enabled' => false, 'api_key' => $fakeKey], $db, $rateLimiter));
    $rOff = $offSvc->search('Calculus help, evenings, under 4000 a month', null, $testIp, null, false);
    diagCheck(
        'AI off returns friendly fallback message and non-empty tutor results',
        $rOff['fallback'] === true
        && $rOff['fallback_error_code'] === 'ai_disabled'
        && $rOff['fallback_message'] === 'AI search is not available right now, showing keyword results'
        && count($rOff['items']) > 0
    );

    // 2. Wrong key (401)
    $client401 = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
    ], $db, $rateLimiter, static fn (): array => ['status' => 401, 'body' => 'Invalid API key']);
    $r401 = (new AiTutorSearchService($client401))->search('Math', null, $testIp, null, false);
    diagCheck(
        'Wrong key (401) maps to http_401, shows friendly line and tutors',
        $r401['fallback'] === true && $r401['fallback_error_code'] === 'http_401' && count($r401['items']) > 0
    );

    // 3. Wrong model (404)
    $client404 = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
    ], $db, $rateLimiter, static fn (): array => ['status' => 404, 'body' => 'Model not found']);
    $r404 = (new AiTutorSearchService($client404))->search('Physics', null, $testIp, null, false);
    diagCheck(
        'Wrong model (404) maps to http_404_model and shows tutors',
        $r404['fallback'] === true && $r404['fallback_error_code'] === 'http_404_model' && count($r404['items']) > 0
    );

    // 4. Timeout (no internet) -> "AI is busy, showing keyword results" + can_retry_ai
    $clientTimeout = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
    ], $db, $rateLimiter, static fn (): array => ['status' => 0, 'body' => '', 'error' => 'timeout']);
    $rTimeout = (new AiTutorSearchService($clientTimeout))->search('Chemistry', null, $testIp, null, false);
    diagCheck(
        'Timeout maps to timeout, shows "AI is busy" + retry flag + tutors',
        $rTimeout['fallback'] === true
        && $rTimeout['fallback_error_code'] === 'timeout'
        && $rTimeout['fallback_message'] === 'AI is busy, showing keyword results'
        && $rTimeout['can_retry_ai'] === true
        && count($rTimeout['items']) > 0
    );

    // 5. SSL failure
    $clientSsl = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
    ], $db, $rateLimiter, static fn (): array => ['status' => 0, 'body' => '', 'error' => 'ssl_error']);
    $rSsl = (new AiTutorSearchService($clientSsl))->search('Biology', null, $testIp, null, false);
    diagCheck(
        'SSL error maps to ssl_error and shows tutors',
        $rSsl['fallback'] === true && $rSsl['fallback_error_code'] === 'ssl_error' && count($rSsl['items']) > 0
    );

    // 6. Invalid JSON silently retries once (recovers on 2nd attempt, or falls back cleanly)
    $badJsonCalls = 0;
    $clientBadJson = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
    ], $db, $rateLimiter, static function () use (&$badJsonCalls): array {
        $badJsonCalls++;
        return ['status' => 200, 'body' => json_encode(['choices' => [['message' => ['content' => 'not-json']]]])];
    });
    $rBadJson = (new AiTutorSearchService($clientBadJson))->search('English', null, $testIp, null, false);
    diagCheck(
        'Invalid JSON retries once silently (2 calls) then falls back cleanly with tutors',
        $badJsonCalls === 2 && $rBadJson['fallback'] === true && $rBadJson['fallback_error_code'] === 'invalid_json' && count($rBadJson['items']) > 0
    );

    // 7. Rate limit (429)
    $client429 = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
    ], $db, $rateLimiter, static fn (): array => ['status' => 429, 'body' => 'Rate limit']);
    $r429 = (new AiTutorSearchService($client429))->search('Economics', null, $testIp, null, false);
    diagCheck(
        'HTTP 429 returns "Too many AI searches, try again in a few minutes" + tutors',
        $r429['fallback'] === true
        && $r429['fallback_error_code'] === 'http_429'
        && $r429['fallback_message'] === 'Too many AI searches, try again in a few minutes'
        && count($r429['items']) > 0
    );

    // 8. Ping diagnostic never leaks API key
    $pingRes = $client401->ping();
    $pingJson = (string) json_encode($pingRes);
    diagCheck(
        'AiClient::ping() returns FAIL/http_401 with fix_hint and never leaks API key',
        $pingRes['verdict'] === 'FAIL'
        && $pingRes['error_code'] === 'http_401'
        && $pingRes['fix_hint'] !== ''
        && !str_contains($pingJson, $fakeKey)
    );
} finally {
    $db->prepare("DELETE FROM ai_requests WHERE feature IN ('tutor_search', 'tutor_why')")->execute();
    $rateLimiter->clear('ai:min:ip:' . $testIp);
    $rateLimiter->clear('ai:hr:ip:' . $testIp);
    $rateLimiter->clear('ai:global:min');
}

// 9. Live HTTP POST /api/ai/tutor-search on localhost:8000 (verifies getJsonBody() fix!)
$cookieFile = tempnam(sys_get_temp_dir(), 'tc_diag_');
try {
    $ch1 = curl_init('http://localhost:8000/tutors');
    curl_setopt_array($ch1, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookieFile, CURLOPT_COOKIEFILE => $cookieFile]);
    $tutorsHtml = (string) curl_exec($ch1);
    curl_close($ch1);
    unset($ch1);

    preg_match('/<meta\s+name="csrf-token"\s+content="([a-f0-9]+)"/i', $tutorsHtml, $m);
    $csrf = $m[1] ?? '';

    $ch2 = curl_init('http://localhost:8000/api/ai/tutor-search');
    curl_setopt_array($ch2, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-CSRF-Token: ' . $csrf],
        CURLOPT_POSTFIELDS => json_encode(['query' => 'Calculus help, evenings, under 4000 a month']),
    ]);
    $apiResp = (string) curl_exec($ch2);
    $apiCode = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);

    $decodedApi = json_decode($apiResp, true);
    $liveOk = $apiCode === 200
        && is_array($decodedApi)
        && ($decodedApi['success'] ?? false) === true
        && (
            !empty($decodedApi['data']['items'])
            || !empty($decodedApi['data']['empty_budget_message'])
        )
        && (
            ($decodedApi['data']['ai_used'] ?? false) === true
            || str_contains((string) ($decodedApi['data']['fallback_message'] ?? ''), 'showing keyword results')
            || str_contains((string) ($decodedApi['data']['fallback_message'] ?? ''), 'Too many AI searches')
        );
    diagCheck(
        'Live POST /api/ai/tutor-search returns HTTP 200 JSON cleanly (no 500)',
        $liveOk,
        "code={$apiCode} body=" . substr($apiResp, 0, 250)
    );

    // 10. POST /admin/ai/test without CSRF returns 419
    $ch3 = curl_init('http://localhost:8000/admin/ai/test');
    curl_setopt_array($ch3, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => '{}',
    ]);
    curl_exec($ch3);
    $adminTestCode = (int) curl_getinfo($ch3, CURLINFO_HTTP_CODE);
    curl_close($ch3);
    diagCheck('POST /admin/ai/test without CSRF returns 419', $adminTestCode === 419);
} finally {
    @unlink((string) $cookieFile);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
