<?php
/**
 * CLI test suite for AI Text Improver (POST /api/ai/improve-text) and
 * AI Review Summary ("What students say" cache + 3-review delta).
 * Run: php tests/ai_content_features_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Model.php';
require_once __DIR__ . '/../app/Models/Course.php';
require_once __DIR__ . '/../app/Models/Review.php';
require_once __DIR__ . '/../app/Services/RateLimiter.php';
require_once __DIR__ . '/../app/Services/AiGuard.php';
require_once __DIR__ . '/../app/Services/AiClient.php';
require_once __DIR__ . '/../app/Services/AiTextImproverService.php';
require_once __DIR__ . '/../app/Services/AiReviewSummaryService.php';

use App\Core\Database;
use App\Services\AiClient;
use App\Services\AiReviewSummaryService;
use App\Services\AiTextImproverService;
use App\Services\RateLimiter;

$passed = 0;
$failed = 0;

function contentCheck(string $label, bool $condition, string $detail = ''): void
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
$fakeKey = 'sk-content-test-' . bin2hex(random_bytes(4));
$testIp = '198.51.100.' . random_int(10, 99);

// Find a tutor and a course owned by someone (or any course) for ownership test
$courseRow = $db->query('SELECT id, tutor_id FROM courses LIMIT 1')->fetch();
$sampleCourseId = $courseRow ? (int) $courseRow['id'] : 0;
$sampleCourseOwnerId = $courseRow ? (int) $courseRow['tutor_id'] : 0;
$otherTutorId = $sampleCourseOwnerId + 99999;

$testSummaryTargetId = 987654;

try {
    // 1. AiTextImproverService validation & ownership
    $improveCalls = 0;
    $mockAi = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
        'rate_per_hour' => 50,
    ], $db, $rateLimiter, static function () use (&$improveCalls): array {
        $improveCalls++;
        return [
            'status' => 200,
            'body' => json_encode([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'improved_text' => '<p>I help HSC students master Calculus with step-by-step weekly practice.</p>',
                        ]),
                    ],
                ]],
            ]),
        ];
    });

    $improver = new AiTextImproverService($mockAi);

    $rBadField = $improver->improve('hourly_rate', 'some draft text here', $otherTutorId, null, $testIp);
    contentCheck('Invalid field returns 422', !$rBadField['ok'] && $rBadField['status'] === 422);

    $rShort = $improver->improve('bio', 'short', $otherTutorId, null, $testIp);
    contentCheck('Draft under 10 chars returns 422', !$rShort['ok'] && $rShort['status'] === 422);

    $rLong = $improver->improve('bio', str_repeat('a', 501), $otherTutorId, null, $testIp);
    contentCheck('Draft over 500 chars returns 422', !$rLong['ok'] && $rLong['status'] === 422);

    if ($sampleCourseId > 0) {
        $rForbidden = $improver->improve('course_description', 'Valid rough course notes here.', $otherTutorId, $sampleCourseId, $testIp);
        contentCheck('Tutor cannot improve another tutor course description (403)', !$rForbidden['ok'] && $rForbidden['status'] === 403);
    }

    $rOk = $improver->improve('bio', '- teach HSC Calculus\n- step by step practice', $otherTutorId, null, $testIp);
    contentCheck(
        'Improve bio returns HTML-stripped improved_text and preserves original_text',
        $rOk['ok'] === true
        && ($rOk['data']['ai_generated'] ?? false) === true
        && ($rOk['data']['improved_text'] ?? '') === 'I help HSC students master Calculus with step-by-step weekly practice.'
        && str_contains((string) ($rOk['data']['original_text'] ?? ''), 'HSC Calculus')
    );

    $disabledImprover = new AiTextImproverService(new AiClient(['enabled' => false, 'api_key' => $fakeKey], $db, $rateLimiter));
    $rDisabled = $disabledImprover->improve('bio', '- teach HSC Calculus\n- step by step practice', $otherTutorId, null, $testIp);
    contentCheck('Disabled AI returns graceful fallback on improve-text', !$rDisabled['ok'] && ($rDisabled['data']['fallback'] ?? false) === true);

    // 2. AiReviewSummaryService (< 3 reviews hidden, caching, and 3-review delta regeneration)
    $summaryCalls = 0;
    $lastSentPayload = null;
    $summaryAi = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
        'rate_per_hour' => 50,
    ], $db, $rateLimiter, static function (string $ep, array $payload) use (&$summaryCalls, &$lastSentPayload): array {
        $summaryCalls++;
        $lastSentPayload = $payload;
        return [
            'status' => 200,
            'body' => json_encode([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'summary' => 'Students consistently highlight clear explanations and patient guidance. Homework feedback is structured and practical.',
                            'tags' => ['Clear explanations', 'Patient teaching', 'Helpful notes', 'Extra fourth tag'],
                        ]),
                    ],
                ]],
            ]),
        ];
    });

    $summaryService = new AiReviewSummaryService($summaryAi, $db);

    // Fewer than 3 reviews -> null (hidden)
    $sLessThan3 = $summaryService->getSummary('tutor', $testSummaryTargetId, 2, ['Great tutor', 'Very clear'], $testIp);
    contentCheck('Review summary hidden when fewer than 3 reviews', $sLessThan3 === null && $summaryCalls === 0);

    // Exactly 3 reviews -> generates and caches
    $s3 = $summaryService->getSummary('tutor', $testSummaryTargetId, 3, [
        'Explains concepts clearly.',
        'Very patient with questions.',
        'Great notes and examples.',
    ], $testIp);
    $sentText = (string) ($lastSentPayload['messages'][1]['content'] ?? '');
    contentCheck(
        'Review summary generates at >= 3 reviews, caps tags at 3, and sends no names',
        $s3 !== null
        && $summaryCalls === 1
        && count($s3['tags']) === 3
        && $s3['cached'] === false
        && !str_contains($sentText, 'student_name')
    );

    // Review count 4 (delta = 1 < 3) -> returns cached, no AI call
    $s4 = $summaryService->getSummary('tutor', $testSummaryTargetId, 4, ['Explains concepts clearly.'], $testIp);
    contentCheck('Review count change < 3 uses cached summary without AI call', $s4 !== null && $s4['cached'] === true && $summaryCalls === 1);

    // Review count 6 (delta = 3 >= 3) -> regenerates!
    $s6 = $summaryService->getSummary('tutor', $testSummaryTargetId, 6, ['Explains concepts clearly.', 'Patient', 'Helpful'], $testIp);
    contentCheck('Review count change >= 3 regenerates summary', $s6 !== null && $s6['cached'] === false && $summaryCalls === 2);

    // Partial renders "What students say" + "AI-generated summary"
    $aiReviewSummary = $s6;
    ob_start();
    require __DIR__ . '/../app/Views/partials/ai-review-summary.php';
    $partialHtml = (string) ob_get_clean();
    contentCheck(
        'Partial renders "What students say" and "AI-generated summary" label',
        str_contains($partialHtml, 'What students say') && str_contains($partialHtml, 'AI-generated summary')
    );
} finally {
    $db->prepare("DELETE FROM ai_review_summaries WHERE target_type = 'tutor' AND target_id = ?")->execute([$testSummaryTargetId]);
    $db->prepare("DELETE FROM ai_requests WHERE feature IN ('improve_text_bio', 'improve_text_course_description', 'review_summary')")->execute();
    $rateLimiter->clear('ai:min:user:' . $otherTutorId);
    $rateLimiter->clear('ai:hr:user:' . $otherTutorId);
    $rateLimiter->clear('ai:min:ip:' . $testIp);
    $rateLimiter->clear('ai:hr:ip:' . $testIp);
    $rateLimiter->clear('ai:global:min');
}

// 3. HTTP CSRF check: POST /api/ai/improve-text without CSRF returns 419
$ch = curl_init('http://localhost:8000/api/ai/improve-text');
if ($ch !== false) {
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['field' => 'bio', 'text' => 'Rough tutor notes']),
        CURLOPT_TIMEOUT => 5,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    contentCheck('POST /api/ai/improve-text without CSRF returns 419', $code === 419);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
