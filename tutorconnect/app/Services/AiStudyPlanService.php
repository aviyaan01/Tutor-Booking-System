<?php
/**
 * AiStudyPlanService: generates a per-class study plan checklist for a student's
 * monthly subscription, strictly validated to exact classes_total items and length limits,
 * and allows the subscription's tutor to edit or approve it.
 */

namespace App\Services;

use App\Core\Database;
use App\Models\SubscriptionStudyPlan;
use PDO;
use Throwable;

class AiStudyPlanService
{
    public const MAX_GOAL_CHARS = 300;
    public const MAX_TOPIC_CHARS = 120;
    public const MAX_ACTIVITY_CHARS = 180;
    public const MAX_HOMEWORK_CHARS = 180;

    private AiClient $aiClient;
    private SubscriptionStudyPlan $planModel;
    private PDO $db;

    public function __construct(
        ?AiClient $aiClient = null,
        ?SubscriptionStudyPlan $planModel = null,
        ?PDO $db = null
    ) {
        $this->db = $db ?? Database::getConnection();
        $this->aiClient = $aiClient ?? new AiClient([], $this->db);
        $this->planModel = $planModel ?? new SubscriptionStudyPlan($this->db);
    }

    /**
     * Generate an AI draft study plan for a student's subscription.
     *
     * @return array{ok:bool,status:int,message:string,data:array<string,mixed>}
     */
    public function generateForStudent(
        int $subscriptionId,
        int $studentId,
        string $rawGoal,
        ?string $rawExamDate = null,
        ?string $clientIp = null
    ): array {
        $sub = $this->loadSubscriptionContext($subscriptionId);
        if (!$sub) {
            return [
                'ok' => false,
                'status' => 404,
                'message' => 'Subscription not found.',
                'data' => ['error_code' => 'not_found'],
            ];
        }

        if ((int) $sub['student_id'] !== $studentId) {
            return [
                'ok' => false,
                'status' => 403,
                'message' => 'You can only create a study plan for your own subscription.',
                'data' => ['error_code' => 'forbidden'],
            ];
        }

        if (($sub['status'] ?? '') !== 'active') {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Study plans can only be generated for active subscriptions.',
                'data' => ['error_code' => 'invalid_status'],
            ];
        }

        $guard = $this->aiClient->getGuard();
        $goal = $guard->stripControlChars($rawGoal);
        $goalLen = mb_strlen($goal, 'UTF-8');
        if ($goalLen < 5) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please enter a study goal of at least 5 characters.',
                'data' => ['error_code' => 'goal_too_short'],
            ];
        }
        if ($goalLen > self::MAX_GOAL_CHARS) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please keep your study goal within ' . self::MAX_GOAL_CHARS . ' characters.',
                'data' => ['error_code' => 'goal_too_long'],
            ];
        }

        $examDate = null;
        $trimmedDate = trim((string) ($rawExamDate ?? ''));
        if ($trimmedDate !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmedDate) || strtotime($trimmedDate) === false) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => 'Please enter a valid exam or deadline date (YYYY-MM-DD).',
                    'data' => ['error_code' => 'invalid_exam_date'],
                ];
            }
            $examDate = $trimmedDate;
        }

        $classesTotal = (int) $sub['classes_total'];
        $classDates = $sub['class_dates'];
        $subjectName = (string) $sub['subject_name'];

        $instruction = implode("\n", [
            "Create a structured {$classesTotal}-class study plan for a student.",
            'Strict rules:',
            '1. Reply in the SAME language the student wrote the goal in (Bangla if Bangla, English if English).',
            "2. Return JSON with key \"items\" containing EXACTLY {$classesTotal} items (class_number 1 through {$classesTotal}).",
            '3. Each item MUST have: class_number (int), topic (string <= 120 chars), activity (string <= 180 chars), homework (string <= 180 chars).',
            '4. Return ONLY valid JSON: {"items":[{"class_number":1,"topic":"...","activity":"...","homework":"..."}]}',
        ]);

        $schema = [
            'items' => [
                'type' => 'array',
                'required' => true,
                'max_items' => $classesTotal,
                'items' => [
                    'type' => 'object',
                    'fields' => [
                        'class_number' => ['type' => 'int', 'required' => true, 'min' => 1, 'max' => $classesTotal],
                        'topic' => ['type' => 'string', 'required' => true, 'max_length' => self::MAX_TOPIC_CHARS, 'non_empty' => true],
                        'activity' => ['type' => 'string', 'required' => true, 'max_length' => self::MAX_ACTIVITY_CHARS, 'non_empty' => true],
                        'homework' => ['type' => 'string', 'required' => true, 'max_length' => self::MAX_HOMEWORK_CHARS, 'non_empty' => true],
                    ],
                ],
            ],
        ];

        $res = $this->aiClient->completeJson(
            'study_plan',
            $instruction,
            $goal,
            [
                'subject_name' => $subjectName,
                'classes_total' => $classesTotal,
                'exam_date' => $examDate,
                'class_dates' => $classDates,
            ],
            $schema,
            $studentId,
            $clientIp
        );

        if (!$res['ok']) {
            return [
                'ok' => false,
                'status' => 200,
                'message' => $res['message'] ?: 'AI assistant is not available right now. Please ask your tutor directly in chat.',
                'data' => [
                    'fallback' => true,
                    'error_code' => $res['error_code'],
                ],
            ];
        }

        $items = $this->validateExactItems($res['data']['items'] ?? [], $classesTotal);
        if ($items === null) {
            return [
                'ok' => false,
                'status' => 200,
                'message' => 'AI study plan could not match the exact class count. Please try again.',
                'data' => [
                    'fallback' => true,
                    'error_code' => 'invalid_study_plan_count',
                ],
            ];
        }

        $this->planModel->upsertDraft($subscriptionId, $goal, $examDate, $subjectName, $items);
        $saved = $this->planModel->findBySubscriptionId($subscriptionId);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'AI study plan draft created. Your tutor can review and approve it.',
            'data' => [
                'ai_generated' => true,
                'label' => 'AI draft, reviewed by your tutor',
                'study_plan' => $saved,
            ],
        ];
    }

    /**
     * Allow the subscription's tutor to edit and/or approve the study plan.
     *
     * @param array<int, array<string, mixed>> $rawItems
     * @return array{ok:bool,status:int,message:string,data:array<string,mixed>}
     */
    public function saveByTutor(
        int $subscriptionId,
        int $tutorId,
        array $rawItems,
        bool $approve
    ): array {
        $sub = $this->loadSubscriptionContext($subscriptionId);
        if (!$sub) {
            return [
                'ok' => false,
                'status' => 404,
                'message' => 'Subscription not found.',
                'data' => ['error_code' => 'not_found'],
            ];
        }

        if ((int) $sub['tutor_id'] !== $tutorId) {
            return [
                'ok' => false,
                'status' => 403,
                'message' => 'You can only review study plans for your own students.',
                'data' => ['error_code' => 'forbidden'],
            ];
        }

        $existing = $this->planModel->findBySubscriptionId($subscriptionId);
        if (!$existing) {
            return [
                'ok' => false,
                'status' => 404,
                'message' => 'No study plan exists for this subscription yet.',
                'data' => ['error_code' => 'not_found'],
            ];
        }

        $classesTotal = (int) $sub['classes_total'];
        $validated = $this->validateExactItems($rawItems, $classesTotal);
        if ($validated === null) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => "Please fill in topic, activity, and homework for all {$classesTotal} classes.",
                'data' => ['error_code' => 'validation_error'],
            ];
        }

        $this->planModel->updateByTutor($subscriptionId, $validated, $tutorId, $approve);
        $updated = $this->planModel->findBySubscriptionId($subscriptionId);

        if ($approve) {
            try {
                (new Notifier())->notify(
                    (int) $sub['student_id'],
                    'study_plan_approved',
                    'Study plan approved',
                    'Your tutor approved your ' . $classesTotal . '-class study plan.',
                    '/student/subscriptions'
                );
            } catch (Throwable $ne) {
                log_error('AiStudyPlanService::saveByTutor notify failed', $ne);
            }
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => $approve ? 'Study plan approved and shared with the student.' : 'Study plan draft updated.',
            'data' => [
                'study_plan' => $updated,
            ],
        ];
    }

    /**
     * Validate exact item count === $classesTotal and sanitize all fields.
     *
     * @param array<int, mixed> $rawItems
     * @return array<int, array{class_number:int,topic:string,activity:string,homework:string}>|null
     */
    public function validateExactItems(array $rawItems, int $classesTotal): ?array
    {
        if (count($rawItems) !== $classesTotal || $classesTotal <= 0) {
            return null;
        }

        $guard = $this->aiClient->getGuard();
        $clean = [];
        $index = 1;

        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                return null;
            }
            $topic = mb_substr($guard->stripControlChars(strip_tags((string) ($item['topic'] ?? ''))), 0, self::MAX_TOPIC_CHARS, 'UTF-8');
            $activity = mb_substr($guard->stripControlChars(strip_tags((string) ($item['activity'] ?? ''))), 0, self::MAX_ACTIVITY_CHARS, 'UTF-8');
            $homework = mb_substr($guard->stripControlChars(strip_tags((string) ($item['homework'] ?? ''))), 0, self::MAX_HOMEWORK_CHARS, 'UTF-8');

            if ($topic === '' || $activity === '' || $homework === '') {
                return null;
            }

            $clean[] = [
                'class_number' => $index++,
                'topic' => $topic,
                'activity' => $activity,
                'homework' => $homework,
            ];
        }

        return count($clean) === $classesTotal ? $clean : null;
    }

    /**
     * Load ONLY non-PII subscription metadata (IDs, status, classes_total, subject_name, class_dates).
     *
     * @return array<string, mixed>|null
     */
    private function loadSubscriptionContext(int $subscriptionId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, student_id, tutor_id, classes_total, status
             FROM subscriptions
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$subscriptionId]);
        $sub = $stmt->fetch();
        if (!$sub) {
            return null;
        }

        $subStmt = $this->db->prepare(
            'SELECT s.name
             FROM tutor_subjects ts
             INNER JOIN subjects s ON s.id = ts.subject_id AND s.is_active = 1
             WHERE ts.tutor_id = ?
             ORDER BY s.name ASC
             LIMIT 3'
        );
        $subStmt->execute([(int) $sub['tutor_id']]);
        $subNames = array_column($subStmt->fetchAll(), 'name');
        $subjectName = !empty($subNames) ? implode(', ', $subNames) : 'General tutoring';

        $dateStmt = $this->db->prepare(
            "SELECT DATE(av.start_time) AS class_date
             FROM bookings b
             INNER JOIN availability_slots av ON av.id = b.slot_id
             WHERE b.subscription_id = ?
             ORDER BY av.start_time ASC"
        );
        $dateStmt->execute([$subscriptionId]);
        $dates = array_column($dateStmt->fetchAll(), 'class_date');

        $classDates = [];
        foreach ($dates as $i => $d) {
            $classDates[] = [
                'class_number' => $i + 1,
                'date' => (string) $d,
            ];
        }

        return [
            'id' => (int) $sub['id'],
            'student_id' => (int) $sub['student_id'],
            'tutor_id' => (int) $sub['tutor_id'],
            'classes_total' => (int) $sub['classes_total'],
            'status' => (string) $sub['status'],
            'subject_name' => $subjectName,
            'class_dates' => $classDates,
        ];
    }
}
