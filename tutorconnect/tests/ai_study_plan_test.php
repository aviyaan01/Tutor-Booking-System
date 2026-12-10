<?php
/**
 * CLI test suite for Subscription AI Study Plan (AiStudyPlanService,
 * SubscriptionStudyPlan model, _study_plan.php partial, and API CSRF checks).
 * Run: php tests/ai_study_plan_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Model.php';
require_once __DIR__ . '/../app/Models/Notification.php';
require_once __DIR__ . '/../app/Models/SubscriptionStudyPlan.php';
require_once __DIR__ . '/../app/Services/Notifier.php';
require_once __DIR__ . '/../app/Services/RateLimiter.php';
require_once __DIR__ . '/../app/Services/AiGuard.php';
require_once __DIR__ . '/../app/Services/AiClient.php';
require_once __DIR__ . '/../app/Services/AiStudyPlanService.php';

use App\Core\Database;
use App\Models\SubscriptionStudyPlan;
use App\Services\AiClient;
use App\Services\AiStudyPlanService;
use App\Services\RateLimiter;

$passed = 0;
$failed = 0;

function spCheck(string $label, bool $condition, string $detail = ''): void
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
$fakeKey = 'sk-studyplan-test-' . bin2hex(random_bytes(4));
$testIp = '198.51.100.' . random_int(100, 199);

$subRow = $db->query("SELECT id, student_id, tutor_id, classes_total FROM subscriptions WHERE status = 'active' LIMIT 1")->fetch();
if (!$subRow) {
    echo "FAIL: No active subscription found in DB for testing.\n";
    exit(1);
}

$subId = (int) $subRow['id'];
$studentId = (int) $subRow['student_id'];
$tutorId = (int) $subRow['tutor_id'];
$classesTotal = (int) $subRow['classes_total'];
$otherStudentId = $studentId + 99999;
$otherTutorId = $tutorId + 99999;

$planModel = new SubscriptionStudyPlan($db);
$existingPlanStmt = $db->prepare('SELECT * FROM subscription_study_plans WHERE subscription_id = ?');
$existingPlanStmt->execute([$subId]);
$backupPlan = $existingPlanStmt->fetch() ?: null;

try {
    // 1. Ownership & input validation
    $serviceDisabled = new AiStudyPlanService(new AiClient(['enabled' => false], $db, $rateLimiter), $planModel, $db);
    $rNotFound = $serviceDisabled->generateForStudent(99999999, $studentId, 'Pass calculus exam', null, $testIp);
    spCheck('Missing subscription returns 404', !$rNotFound['ok'] && $rNotFound['status'] === 404);

    $rForbiddenStudent = $serviceDisabled->generateForStudent($subId, $otherStudentId, 'Pass calculus exam', null, $testIp);
    spCheck('Non-owner student returns 403', !$rForbiddenStudent['ok'] && $rForbiddenStudent['status'] === 403);

    $rShortGoal = $serviceDisabled->generateForStudent($subId, $studentId, 'Hi', null, $testIp);
    spCheck('Goal < 5 chars returns 422', !$rShortGoal['ok'] && $rShortGoal['status'] === 422);

    $rLongGoal = $serviceDisabled->generateForStudent($subId, $studentId, str_repeat('a', 301), null, $testIp);
    spCheck('Goal > 300 chars returns 422', !$rLongGoal['ok'] && $rLongGoal['status'] === 422);

    $rBadDate = $serviceDisabled->generateForStudent($subId, $studentId, 'Prepare for final exam', '12-31-2026', $testIp);
    spCheck('Invalid exam_date returns 422', !$rBadDate['ok'] && $rBadDate['status'] === 422);

    // 2. Wrong item count rejected
    $wrongCountAi = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
        'rate_per_hour' => 50,
    ], $db, $rateLimiter, static fn (): array => [
        'status' => 200,
        'body' => json_encode([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'items' => [
                            ['class_number' => 1, 'topic' => 'Only one item', 'activity' => 'Practice', 'homework' => 'Sheet 1'],
                        ],
                    ]),
                ],
            ]],
        ]),
    ]);
    $rWrongCount = (new AiStudyPlanService($wrongCountAi, $planModel, $db))
        ->generateForStudent($subId, $studentId, 'Prepare for HSC Math exam', '2026-12-30', $testIp);
    spCheck(
        'Mismatched item count is rejected cleanly',
        !$rWrongCount['ok'] && ($rWrongCount['data']['error_code'] ?? '') === 'invalid_study_plan_count'
    );

    // 3. Valid exact classes_total items + privacy check + stored as ai_draft
    $capturedPayload = null;
    $validAi = new AiClient([
        'enabled' => true,
        'api_key' => $fakeKey,
        'cache_ttl' => 0,
        'rate_per_min' => 20,
        'rate_per_hour' => 50,
    ], $db, $rateLimiter, static function (string $ep, array $payload) use (&$capturedPayload, $classesTotal): array {
        $capturedPayload = $payload;
        $items = [];
        for ($i = 1; $i <= $classesTotal; $i++) {
            $items[] = [
                'class_number' => $i,
                'topic' => "<b>Topic {$i}</b>: Core concept",
                'activity' => "Guided problem solving {$i}",
                'homework' => "Worksheet {$i}",
            ];
        }
        return [
            'status' => 200,
            'body' => json_encode([
                'choices' => [[
                    'message' => [
                        'content' => json_encode(['items' => $items]),
                    ],
                ]],
            ]),
        ];
    });

    $validService = new AiStudyPlanService($validAi, $planModel, $db);
    $rOk = $validService->generateForStudent($subId, $studentId, 'Master calculus for HSC exam', '2026-12-30', $testIp);
    $sentContent = (string) ($capturedPayload['messages'][1]['content'] ?? '');
    spCheck(
        'Prompt sends only goal, subject_name, classes_total, exam_date, class_dates (no emails/phones)',
        !str_contains($sentContent, '@')
        && str_contains($sentContent, 'DATA:CLASSES_TOTAL')
        && str_contains($sentContent, (string) $classesTotal)
    );
    spCheck(
        'Valid study plan saved as ai_draft with exact classes_total items and HTML stripped',
        $rOk['ok'] === true
        && ($rOk['data']['label'] ?? '') === 'AI draft, reviewed by your tutor'
        && ($rOk['data']['study_plan']['status'] ?? '') === 'ai_draft'
        && count($rOk['data']['study_plan']['items'] ?? []) === $classesTotal
        && ($rOk['data']['study_plan']['items'][0]['topic'] ?? '') === 'Topic 1: Core concept'
    );

    // 4. Tutor edit & approve + non-owner tutor blocked
    $editedItems = $rOk['data']['study_plan']['items'];
    $editedItems[0]['topic'] = 'Updated Topic 1 by Tutor';

    $rOtherTutor = $validService->saveByTutor($subId, $otherTutorId, $editedItems, true);
    spCheck('Non-owner tutor cannot edit/approve study plan (403)', !$rOtherTutor['ok'] && $rOtherTutor['status'] === 403);

    $rApprove = $validService->saveByTutor($subId, $tutorId, $editedItems, true);
    spCheck(
        'Owner tutor can edit and approve study plan',
        $rApprove['ok'] === true
        && ($rApprove['data']['study_plan']['status'] ?? '') === 'tutor_approved'
        && (int) ($rApprove['data']['study_plan']['approved_by'] ?? 0) === $tutorId
        && ($rApprove['data']['study_plan']['items'][0]['topic'] ?? '') === 'Updated Topic 1 by Tutor'
    );

    // 5. Partial rendering check for draft label
    $sub = [
        'id' => $subId,
        'status' => 'active',
        'classes_total' => $classesTotal,
        'sessions' => [],
        'study_plan' => $rOk['data']['study_plan'],
    ];
    $studyPlanRole = 'student';
    ob_start();
    require __DIR__ . '/../app/Views/subscriptions/_study_plan.php';
    $html = (string) ob_get_clean();
    spCheck('Partial renders "AI draft, reviewed by your tutor" label', str_contains($html, 'AI draft, reviewed by your tutor'));
} finally {
    // Restore original DB state
    $db->prepare('DELETE FROM subscription_study_plans WHERE subscription_id = ?')->execute([$subId]);
    if ($backupPlan) {
        $restore = $db->prepare(
            'INSERT INTO subscription_study_plans
                (id, subscription_id, goal, exam_date, subject_name, items_json, status, approved_by, approved_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $restore->execute([
            $backupPlan['id'],
            $backupPlan['subscription_id'],
            $backupPlan['goal'],
            $backupPlan['exam_date'],
            $backupPlan['subject_name'],
            $backupPlan['items_json'],
            $backupPlan['status'],
            $backupPlan['approved_by'],
            $backupPlan['approved_at'],
            $backupPlan['created_at'],
            $backupPlan['updated_at'],
        ]);
    }
    $db->prepare("DELETE FROM ai_requests WHERE feature = 'study_plan'")->execute();
    $db->prepare("DELETE FROM notifications WHERE user_id = ? AND message LIKE '%study plan%'")->execute([$studentId]);
    $rateLimiter->clear('ai:min:user:' . $studentId);
    $rateLimiter->clear('ai:hr:user:' . $studentId);
    $rateLimiter->clear('ai:global:min');
}

// 6. HTTP CSRF checks
foreach (['study-plan', 'study-plan/save'] as $suffix) {
    $ch = curl_init("http://localhost:8000/api/subscriptions/{$subId}/{$suffix}");
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['goal' => 'Test']),
            CURLOPT_TIMEOUT => 5,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        spCheck("POST /api/subscriptions/{$subId}/{$suffix} without CSRF returns 419", $code === 419);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
