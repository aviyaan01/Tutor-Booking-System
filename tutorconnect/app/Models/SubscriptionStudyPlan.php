<?php
/**
 * Model for subscription_study_plans (AI-generated per-class checklists reviewed by the tutor).
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class SubscriptionStudyPlan
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySubscriptionId(int $subscriptionId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, subscription_id, goal, exam_date, subject_name, items_json, status, approved_by, approved_at, created_at, updated_at
             FROM subscription_study_plans
             WHERE subscription_id = ?
             LIMIT 1'
        );
        $stmt->execute([$subscriptionId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $items = json_decode((string) ($row['items_json'] ?? '[]'), true);
        $row['items'] = is_array($items) ? $items : [];
        return $row;
    }

    /**
     * Fetch study plans for a list of subscription IDs keyed by subscription_id.
     *
     * @param array<int, int> $subscriptionIds
     * @return array<int, array<string, mixed>>
     */
    public function mapBySubscriptionIds(array $subscriptionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $subscriptionIds), static fn (int $v): bool => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT id, subscription_id, goal, exam_date, subject_name, items_json, status, approved_by, approved_at, created_at, updated_at
             FROM subscription_study_plans
             WHERE subscription_id IN ({$placeholders})"
        );
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();

        $map = [];
        foreach ($rows as $row) {
            $items = json_decode((string) ($row['items_json'] ?? '[]'), true);
            $row['items'] = is_array($items) ? $items : [];
            $map[(int) $row['subscription_id']] = $row;
        }
        return $map;
    }

    /**
     * @param array<int, array{class_number:int,topic:string,activity:string,homework:string}> $items
     */
    public function upsertDraft(
        int $subscriptionId,
        string $goal,
        ?string $examDate,
        string $subjectName,
        array $items
    ): void {
        $itemsJson = (string) json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $this->db->prepare(
            "INSERT INTO subscription_study_plans
                (subscription_id, goal, exam_date, subject_name, items_json, status, approved_by, approved_at)
             VALUES (?, ?, ?, ?, ?, 'ai_draft', NULL, NULL)
             ON DUPLICATE KEY UPDATE
                goal = VALUES(goal),
                exam_date = VALUES(exam_date),
                subject_name = VALUES(subject_name),
                items_json = VALUES(items_json),
                status = 'ai_draft',
                approved_by = NULL,
                approved_at = NULL,
                updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([
            $subscriptionId,
            mb_substr($goal, 0, 300, 'UTF-8'),
            $examDate,
            mb_substr($subjectName, 0, 120, 'UTF-8'),
            $itemsJson,
        ]);
    }

    /**
     * @param array<int, array{class_number:int,topic:string,activity:string,homework:string}> $items
     */
    public function updateByTutor(int $subscriptionId, array $items, int $tutorId, bool $approve): void
    {
        $itemsJson = (string) json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $status = $approve ? 'tutor_approved' : 'ai_draft';
        $approvedBy = $approve ? $tutorId : null;
        $approvedAt = $approve ? date('Y-m-d H:i:s') : null;

        $stmt = $this->db->prepare(
            'UPDATE subscription_study_plans
             SET items_json = ?, status = ?, approved_by = ?, approved_at = ?, updated_at = CURRENT_TIMESTAMP
             WHERE subscription_id = ?'
        );
        $stmt->execute([
            $itemsJson,
            $status,
            $approvedBy,
            $approvedAt,
            $subscriptionId,
        ]);
    }
}
